<?php

namespace App\Http\Controllers;

use App\Contracts\ServicioIA;
use App\Enums\EstadoConversacion;
use App\Jobs\ProcesarAudioMensajeConIA;
use App\Jobs\ProcesarImagenAudioMensajeConIA;
use App\Models\AudioMensaje;
use App\Models\Conversacion;
use App\Models\ImagenMensaje;
use App\Models\Mensaje;
use App\Models\ResultadoAnalisisImagen;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class ConversacionController extends Controller
{
    public function __construct(private readonly ServicioIA $servicioIA) {}

    public function index(Request $request): Response
    {
        $conversaciones = $request->user()
            ->conversaciones()
            ->latest()
            ->get();

        return Inertia::render('Conversaciones/Index', [
            'conversaciones' => $conversaciones,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $conversacion = $request->user()->conversaciones()->create([
            'titulo' => 'Nueva consulta '.now()->format('d/m H:i'),
            'estado' => EstadoConversacion::Activa,
        ]);

        return redirect()->route('conversaciones.show', $conversacion);
    }

    public function show(Request $request, Conversacion $conversacion): Response
    {
        if ((int) $conversacion->user_id !== (int) $request->user()->id) {
            abort(403);
        }

        return Inertia::render('Conversaciones/Show', [
            'conversacion' => $conversacion->load([
                'mensajes' => function ($query) {
                    $query->oldest()->orderBy('id')->with(['imagenes', 'audios', 'resultadoAnalisis']);
                },
            ]),
        ]);
    }

    public function storeMensaje(Request $request, Conversacion $conversacion): RedirectResponse
    {
        if ((int) $conversacion->user_id !== (int) $request->user()->id) {
            abort(403);
        }

        $validated = $request->validate([
            'contenido' => 'nullable|string|max:5000',
            'imagenes' => 'nullable|array|max:5',
            'imagenes.*' => 'file|mimes:jpeg,jpg,png,webp|max:5120',
            'audio' => [
                'nullable',
                'file',
                'max:10240',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (! $value instanceof UploadedFile) {
                        return;
                    }

                    if ($this->audioAdjuntoEsPermitido($value)) {
                        return;
                    }

                    $fail('El audio adjunto no tiene un formato permitido.');
                },
            ],
        ]);

        $contenido = trim((string) ($validated['contenido'] ?? ''));
        $archivosImagenes = $request->file('imagenes', []);
        $archivoAudio = $request->file('audio');
        $tieneAudioAdjunto = $archivoAudio instanceof UploadedFile;

        if ($contenido === '' && empty($archivosImagenes) && ! $tieneAudioAdjunto) {
            return back()->withErrors(['contenido' => 'Escribe un mensaje o adjunta al menos una imagen o audio.']);
        }

        $rutasImagenesGuardadas = [];
        $rutasAudiosGuardados = [];
        $procesamientoAudioPendiente = null;
        $procesamientoImagenAudioPendiente = null;

        try {
            DB::transaction(function () use ($request, $conversacion, $contenido, $archivosImagenes, $archivoAudio, &$rutasImagenesGuardadas, &$rutasAudiosGuardados, &$procesamientoAudioPendiente, &$procesamientoImagenAudioPendiente): void {
                $contenidoMensaje = $contenido;
                $tieneImagenYAudio = ! empty($archivosImagenes) && $archivoAudio instanceof UploadedFile;
                $esMensajeSoloAudio = $contenido === '' && empty($archivosImagenes) && $archivoAudio instanceof UploadedFile;

                if ($contenidoMensaje === '') {
                    if ($tieneImagenYAudio) {
                        $contenidoMensaje = 'Imagen y audio adjuntos.';
                    } elseif (! empty($archivosImagenes)) {
                        $contenidoMensaje = 'Imagen adjunta.';
                    } elseif ($archivoAudio instanceof UploadedFile) {
                        $contenidoMensaje = 'Audio adjunto.';
                    }
                } elseif ($tieneImagenYAudio) {
                    // Si tiene texto e imagen+audio, el texto ya está en $contenidoMensaje
                    // pero podemos añadir una nota interna o simplemente dejarlo así.
                }

                $mensajeUsuario = $conversacion->mensajes()->create([
                    'user_id' => $request->user()->id,
                    'rol' => 'usuario',
                    'contenido' => $contenidoMensaje,
                    'estado_ia' => $esMensajeSoloAudio || $tieneImagenYAudio ? 'procesando' : 'completado',
                ]);

                $imagenesGuardadas = $this->guardarImagenes($mensajeUsuario->id, $archivosImagenes, $rutasImagenesGuardadas);
                $audioGuardado = null;

                if ($archivoAudio instanceof UploadedFile) {
                    $audioGuardado = $this->guardarAudio($mensajeUsuario->id, $archivoAudio, $rutasAudiosGuardados);
                }

                if ($tieneImagenYAudio && $audioGuardado instanceof AudioMensaje) {
                    $mensajeAsistente = $conversacion->mensajes()->create([
                        'user_id' => null,
                        'rol' => 'asistente',
                        'contenido' => 'Analizando imagen y audio...',
                        'estado_ia' => 'procesando',
                    ]);

                    $procesamientoImagenAudioPendiente = [
                        'mensaje_usuario_id' => $mensajeUsuario->id,
                        'audio_mensaje_id' => $audioGuardado->id,
                        'mensaje_asistente_id' => $mensajeAsistente->id,
                    ];
                } elseif (! empty($imagenesGuardadas)) {
                    $imagenesBase64 = $this->cargarImagenesBase64($imagenesGuardadas);
                    $resultado = $this->servicioIA->analizarImagenes($contenido, $conversacion, $imagenesBase64);
                    $respuestaVisual = trim((string) ($resultado['respuesta_texto'] ?? ''));
                    $analisisImagenConError = $this->resultadoImagenIndicaErrorTecnico($respuestaVisual);
                    $estadoIA = $analisisImagenConError ? 'error' : 'completado';
                    $errorIA = $analisisImagenConError ? $respuestaVisual : null;
                    $timestamp = now();

                    ResultadoAnalisisImagen::create([
                        'mensaje_id' => $mensajeUsuario->id,
                        'cultivo_detectado' => $resultado['cultivo_detectado'],
                        'problema_detectado' => $resultado['problema_detectado'],
                        'nivel_confianza' => $resultado['nivel_confianza'],
                        'nivel_gravedad' => $resultado['nivel_gravedad'],
                        'accion_sugerida' => $resultado['accion_sugerida'],
                        'requiere_asesor_humano' => $resultado['requiere_asesor_humano'],
                        'respuesta_texto' => $respuestaVisual,
                    ]);

                    $mensajeUsuario->update([
                        'estado_ia' => $estadoIA,
                        'error_ia' => $errorIA,
                        'procesado_ia_en' => $timestamp,
                    ]);

                    $conversacion->mensajes()->create([
                        'user_id' => null,
                        'rol' => 'asistente',
                        'contenido' => $respuestaVisual,
                        'estado_ia' => $estadoIA,
                        'error_ia' => $errorIA,
                        'procesado_ia_en' => $timestamp,
                    ]);
                } elseif ($esMensajeSoloAudio && $audioGuardado instanceof AudioMensaje) {
                    $mensajeAsistente = $conversacion->mensajes()->create([
                        'user_id' => null,
                        'rol' => 'asistente',
                        'contenido' => 'Estoy transcribiendo tu audio. En un momento tendré la respuesta.',
                        'estado_ia' => 'procesando',
                    ]);

                    $procesamientoAudioPendiente = [
                        'mensaje_usuario_id' => $mensajeUsuario->id,
                        'audio_mensaje_id' => $audioGuardado->id,
                        'mensaje_asistente_id' => $mensajeAsistente->id,
                    ];
                } elseif ($contenido !== '') {
                    $respuestaAsistente = $this->mensajeErrorRespuestaGenerica();
                    $estadoRespuestaAsistente = 'error';
                    $errorRespuestaAsistente = $respuestaAsistente;

                    try {
                        $respuestaGenerada = trim($this->servicioIA->generarRespuesta($contenido, $conversacion));
                    } catch (Throwable $exception) {
                        report($exception);
                        $respuestaGenerada = $this->mensajeErrorRespuestaGenerica();
                    }

                    if ($this->respuestaIndicaErrorDeGeneracion($respuestaGenerada)) {
                        $respuestaAsistente = $this->normalizarMensajeErrorDeGeneracion($respuestaGenerada);
                    } else {
                        $respuestaAsistente = $respuestaGenerada;
                        $estadoRespuestaAsistente = 'completado';
                        $errorRespuestaAsistente = null;
                    }

                    $conversacion->mensajes()->create([
                        'user_id' => null,
                        'rol' => 'asistente',
                        'contenido' => $respuestaAsistente,
                        'estado_ia' => $estadoRespuestaAsistente,
                        'error_ia' => $errorRespuestaAsistente,
                    ]);
                }
            });
        } catch (Throwable $exception) {
            if (! empty($rutasImagenesGuardadas)) {
                Storage::disk('private')->delete($rutasImagenesGuardadas);
            }

            if (! empty($rutasAudiosGuardados)) {
                Storage::disk('private')->delete($rutasAudiosGuardados);
            }

            throw $exception;
        }

        if ($procesamientoAudioPendiente !== null) {
            ProcesarAudioMensajeConIA::dispatch(
                $procesamientoAudioPendiente['mensaje_usuario_id'],
                $procesamientoAudioPendiente['audio_mensaje_id'],
                $procesamientoAudioPendiente['mensaje_asistente_id'],
            )->onConnection('database');
        }

        if ($procesamientoImagenAudioPendiente !== null) {
            ProcesarImagenAudioMensajeConIA::dispatch(
                $procesamientoImagenAudioPendiente['mensaje_usuario_id'],
                $procesamientoImagenAudioPendiente['audio_mensaje_id'],
                $procesamientoImagenAudioPendiente['mensaje_asistente_id'],
            )->onConnection('database');
        }

        return back();
    }

    public function generarAudioAsistente(Request $request, Mensaje $mensaje): JsonResponse
    {
        if ((int) $mensaje->conversacion->user_id !== (int) $request->user()->id) {
            abort(403);
        }

        if ($mensaje->rol !== 'asistente') {
            return response()->json([
                'ok' => false,
                'message' => 'Solo se puede generar audio para respuestas del asistente.',
            ], 422);
        }

        if ($mensaje->estado_ia === 'procesando') {
            return response()->json([
                'ok' => false,
                'message' => 'La respuesta aun esta en proceso. Intenta de nuevo en unos segundos.',
            ], 409);
        }

        $contenido = trim((string) $mensaje->contenido);

        if ($contenido === '') {
            return response()->json([
                'ok' => false,
                'message' => 'No pude generar audio para una respuesta vacia.',
            ], 422);
        }

        $audioExistente = $mensaje->audios()->oldest('id')->first();

        if ($audioExistente instanceof AudioMensaje) {
            return response()->json([
                'ok' => true,
                'audio' => $this->payloadAudioMensaje($audioExistente),
            ]);
        }

        $resultado = $this->servicioIA->sintetizarAudioRespuesta($contenido, $mensaje->conversacion);
        $audioWav = $resultado['audio_wav'] ?? null;

        if (! is_string($audioWav) || $audioWav === '') {
            return response()->json([
                'ok' => false,
                'message' => trim((string) ($resultado['error'] ?? 'No pude generar el audio de esta respuesta en este momento.')),
            ], 502);
        }

        $extension = trim((string) ($resultado['extension'] ?? 'wav'));

        if ($extension === '') {
            $extension = 'wav';
        }

        $mimeType = trim((string) ($resultado['mime_type'] ?? 'audio/wav'));

        if ($mimeType === '') {
            $mimeType = 'audio/wav';
        }

        $ruta = 'audios_chat/tts/'.now()->format('Y/m').'/mensaje_'.$mensaje->id.'_'.str_replace('.', '', uniqid('', true)).'.'.$extension;
        $guardado = Storage::disk('private')->put($ruta, $audioWav);

        if (! $guardado) {
            return response()->json([
                'ok' => false,
                'message' => 'No pude guardar el audio generado. Intenta de nuevo.',
            ], 500);
        }

        $audioCreado = $mensaje->audios()->create([
            'ruta_almacenamiento' => $ruta,
            'nombre_original' => 'respuesta-asistente-'.$mensaje->id.'.'.$extension,
            'tipo_mime' => $mimeType,
            'tamano_bytes' => strlen($audioWav),
            'duracion_segundos' => null,
        ]);

        return response()->json([
            'ok' => true,
            'audio' => $this->payloadAudioMensaje($audioCreado),
        ]);
    }

    public function verImagen(Request $request, ImagenMensaje $imagenMensaje): StreamedResponse
    {
        $mensaje = $imagenMensaje->mensaje;

        if ((int) $mensaje->conversacion->user_id !== (int) $request->user()->id) {
            abort(403);
        }

        if (! Storage::disk('private')->exists($imagenMensaje->ruta_almacenamiento)) {
            abort(404);
        }

        return Storage::disk('private')->response(
            $imagenMensaje->ruta_almacenamiento,
            $imagenMensaje->nombre_original,
            ['Content-Type' => $imagenMensaje->tipo_mime]
        );
    }

    public function verAudio(Request $request, AudioMensaje $audioMensaje): StreamedResponse
    {
        $mensaje = $audioMensaje->mensaje;

        if ((int) $mensaje->conversacion->user_id !== (int) $request->user()->id) {
            abort(403);
        }

        if (! Storage::disk('private')->exists($audioMensaje->ruta_almacenamiento)) {
            abort(404);
        }

        return Storage::disk('private')->response(
            $audioMensaje->ruta_almacenamiento,
            $audioMensaje->nombre_original,
            ['Content-Type' => $audioMensaje->tipo_mime]
        );
    }

    /**
     * @return array{id: int, nombre_original: string, tipo_mime: string}
     */
    private function payloadAudioMensaje(AudioMensaje $audioMensaje): array
    {
        return [
            'id' => (int) $audioMensaje->id,
            'nombre_original' => (string) $audioMensaje->nombre_original,
            'tipo_mime' => (string) $audioMensaje->tipo_mime,
        ];
    }

    /**
     * @param  UploadedFile[]  $archivos
     * @param  array<int, string>  $rutasGuardadas
     * @return ImagenMensaje[]
     */
    private function guardarImagenes(int $mensajeId, array $archivos, array &$rutasGuardadas): array
    {
        $guardadas = [];

        foreach ($archivos as $archivo) {
            if (! ($archivo instanceof UploadedFile)) {
                continue;
            }

            $ruta = $archivo->store('imagenes_chat', 'private');

            if ($ruta === false) {
                throw new RuntimeException('No se pudo guardar la imagen adjunta.');
            }

            $rutasGuardadas[] = $ruta;

            $guardadas[] = ImagenMensaje::create([
                'mensaje_id' => $mensajeId,
                'ruta_almacenamiento' => $ruta,
                'nombre_original' => $archivo->getClientOriginalName(),
                'tipo_mime' => $archivo->getMimeType() ?? 'image/jpeg',
                'tamano_bytes' => $archivo->getSize(),
            ]);
        }

        return $guardadas;
    }

    /**
     * @param  array<int, string>  $rutasGuardadas
     */
    private function guardarAudio(int $mensajeId, UploadedFile $archivo, array &$rutasGuardadas): AudioMensaje
    {
        $ruta = $archivo->store('audios_chat', 'private');

        if ($ruta === false) {
            throw new RuntimeException('No se pudo guardar el audio adjunto.');
        }

        $rutasGuardadas[] = $ruta;

        return AudioMensaje::create([
            'mensaje_id' => $mensajeId,
            'ruta_almacenamiento' => $ruta,
            'nombre_original' => $archivo->getClientOriginalName(),
            'tipo_mime' => $archivo->getMimeType() ?? 'audio/webm',
            'tamano_bytes' => $archivo->getSize(),
            'duracion_segundos' => null,
        ]);
    }

    private function audioAdjuntoEsPermitido(UploadedFile $archivo): bool
    {
        $mimeTypesPermitidos = [
            'audio/webm',
            'video/webm',
            'audio/ogg',
            'application/ogg',
            'audio/mpeg',
            'audio/mp3',
            'audio/wav',
            'audio/x-wav',
            'audio/wave',
            'audio/mp4',
            'audio/aac',
            'audio/x-m4a',
        ];

        $mimeTypesDetectados = array_filter([
            $this->normalizarMimeType((string) $archivo->getMimeType()),
            $this->normalizarMimeType((string) $archivo->getClientMimeType()),
        ]);

        foreach ($mimeTypesDetectados as $mimeTypeDetectado) {
            if (in_array($mimeTypeDetectado, $mimeTypesPermitidos, true)) {
                return true;
            }
        }

        return false;
    }

    private function normalizarMimeType(string $mimeType): string
    {
        $mimeTypeNormalizado = trim(strtolower($mimeType));

        if ($mimeTypeNormalizado === '') {
            return '';
        }

        return trim(explode(';', $mimeTypeNormalizado)[0]);
    }

    private function respuestaIndicaErrorDeGeneracion(string $respuesta): bool
    {
        $respuestaNormalizada = $this->normalizarTexto($respuesta);

        if ($respuestaNormalizada === '') {
            return true;
        }

        return str_contains($respuestaNormalizada, 'servicio de ia no respondi')
            || str_contains($respuestaNormalizada, 'temporalmente inestable')
            || str_contains($respuestaNormalizada, 'temporalmente ocupado')
            || str_contains($respuestaNormalizada, 'no pude obtener una respuesta de gemini')
            || str_contains($respuestaNormalizada, 'no pude obtener una respuesta del asistente')
            || str_contains($respuestaNormalizada, 'configuracion ssl')
            || str_contains($respuestaNormalizada, 'configuración ssl')
            || str_contains($respuestaNormalizada, 'configuracion de gemini')
            || str_contains($respuestaNormalizada, 'configuración de gemini')
            || str_contains($respuestaNormalizada, 'limite temporal de consultas')
            || str_contains($respuestaNormalizada, 'límite temporal de consultas');
    }

    private function resultadoImagenIndicaErrorTecnico(string $respuestaVisual): bool
    {
        $respuestaNormalizada = $this->normalizarTexto($respuestaVisual);

        if ($respuestaNormalizada === '') {
            return true;
        }

        return str_contains($respuestaNormalizada, 'no pude analizar la imagen en este momento')
            || str_contains($respuestaNormalizada, 'no se pudo conectar al servicio de ia')
            || str_contains($respuestaNormalizada, 'devolvio un error al analizar la imagen')
            || str_contains($respuestaNormalizada, 'devolvi� un error al analizar la imagen')
            || str_contains($respuestaNormalizada, 'no se pudo interpretar la respuesta del anal')
            || str_contains($respuestaNormalizada, 'no pude generar una respuesta del anal');
    }

    private function normalizarMensajeErrorDeGeneracion(string $respuesta): string
    {
        $respuesta = trim($respuesta);

        if ($respuesta === '') {
            return $this->mensajeErrorRespuestaGenerica();
        }

        return $respuesta;
    }

    private function mensajeErrorRespuestaGenerica(): string
    {
        return 'El servicio de IA no respondió a tiempo o está temporalmente inestable. Intenta de nuevo en breve.';
    }

    private function normalizarTexto(string $texto): string
    {
        return mb_strtolower(trim($texto));
    }

    private function contenidoEsContextoGuiadoSoloImagen(string $contenido): bool
    {
        return (bool) preg_match(
            '/^Cultivo seleccionado:\s*.+?\.\s*El usuario adjunt[oó]\s+(?:una imagen|\d+\s+im[aá]genes|varias\s+im[aá]genes)\s+para an[aá]lisis\.\s*$/iu',
            trim($contenido)
        );
    }

    /**
     * @param  ImagenMensaje[]  $imagenes
     * @return array<int, array{mime_type: string, data: string}>
     */
    private function cargarImagenesBase64(array $imagenes): array
    {
        $resultado = [];

        foreach ($imagenes as $imagen) {
            $contenido = Storage::disk('private')->get($imagen->ruta_almacenamiento);

            if ($contenido === null) {
                continue;
            }

            $resultado[] = [
                'mime_type' => $imagen->tipo_mime,
                'data' => base64_encode($contenido),
            ];
        }

        return $resultado;
    }
}
