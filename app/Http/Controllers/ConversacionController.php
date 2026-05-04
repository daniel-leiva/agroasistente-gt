<?php

namespace App\Http\Controllers;

use App\Contracts\ServicioIA;
use App\Enums\EstadoConversacion;
use App\Models\AudioMensaje;
use App\Models\Conversacion;
use App\Models\ImagenMensaje;
use App\Models\ResultadoAnalisisImagen;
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
                    $query->oldest()->with(['imagenes', 'audios', 'resultadoAnalisis']);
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

        try {
            DB::transaction(function () use ($request, $conversacion, $contenido, $archivosImagenes, $archivoAudio, &$rutasImagenesGuardadas, &$rutasAudiosGuardados): void {
                $contenidoMensaje = $contenido;
                $esMensajeSoloAudio = $contenido === '' && empty($archivosImagenes) && $archivoAudio instanceof UploadedFile;

                if ($contenidoMensaje === '') {
                    if (! empty($archivosImagenes)) {
                        $contenidoMensaje = 'Imagen adjunta para analisis.';
                    } elseif ($archivoAudio instanceof UploadedFile) {
                        $contenidoMensaje = 'Audio adjunto. Transcripcion pendiente.';
                    }
                }

                $mensajeUsuario = $conversacion->mensajes()->create([
                    'user_id' => $request->user()->id,
                    'rol' => 'usuario',
                    'contenido' => $contenidoMensaje,
                ]);

                $imagenesGuardadas = $this->guardarImagenes($mensajeUsuario->id, $archivosImagenes, $rutasImagenesGuardadas);
                $audioGuardado = null;

                if ($archivoAudio instanceof UploadedFile) {
                    $audioGuardado = $this->guardarAudio($mensajeUsuario->id, $archivoAudio, $rutasAudiosGuardados);
                }

                if (! empty($imagenesGuardadas)) {
                    $imagenesBase64 = $this->cargarImagenesBase64($imagenesGuardadas);
                    $resultado = $this->servicioIA->analizarImagenes($contenido, $conversacion, $imagenesBase64);

                    ResultadoAnalisisImagen::create([
                        'mensaje_id' => $mensajeUsuario->id,
                        'cultivo_detectado' => $resultado['cultivo_detectado'],
                        'problema_detectado' => $resultado['problema_detectado'],
                        'nivel_confianza' => $resultado['nivel_confianza'],
                        'nivel_gravedad' => $resultado['nivel_gravedad'],
                        'accion_sugerida' => $resultado['accion_sugerida'],
                        'requiere_asesor_humano' => $resultado['requiere_asesor_humano'],
                        'respuesta_texto' => $resultado['respuesta_texto'],
                    ]);

                    $conversacion->mensajes()->create([
                        'user_id' => null,
                        'rol' => 'asistente',
                        'contenido' => $resultado['respuesta_texto'],
                    ]);
                } elseif ($esMensajeSoloAudio && $audioGuardado instanceof AudioMensaje) {
                    $resultadoTranscripcion = $this->transcribirAudioGuardado($audioGuardado, $conversacion);
                    $transcripcion = $resultadoTranscripcion['transcripcion'];
                    $errorTranscripcion = $resultadoTranscripcion['error'];

                    if (is_string($transcripcion) && trim($transcripcion) !== '') {
                        $mensajeUsuario->update([
                            'contenido' => 'Transcripcion del audio: '.trim($transcripcion),
                        ]);

                        $conversacion->mensajes()->create([
                            'user_id' => null,
                            'rol' => 'asistente',
                            'contenido' => $this->servicioIA->generarRespuesta($transcripcion, $conversacion),
                        ]);
                    } else {
                        $mensajeError = is_string($errorTranscripcion) && trim($errorTranscripcion) !== ''
                            ? trim($errorTranscripcion)
                            : 'No pude transcribir el audio. Intenta grabarlo de nuevo con menos ruido.';

                        $mensajeUsuario->update([
                            'contenido' => 'Audio adjunto. '.$mensajeError,
                        ]);

                        $conversacion->mensajes()->create([
                            'user_id' => null,
                            'rol' => 'asistente',
                            'contenido' => $mensajeError,
                        ]);
                    }
                } elseif ($contenido !== '') {
                    $conversacion->mensajes()->create([
                        'user_id' => null,
                        'rol' => 'asistente',
                        'contenido' => $this->servicioIA->generarRespuesta($contenido, $conversacion),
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

        return back();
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

    /**
     * @return array{transcripcion: string|null, error: string|null}
     */
    private function transcribirAudioGuardado(AudioMensaje $audioMensaje, Conversacion $conversacion): array
    {
        try {
            $contenido = Storage::disk('private')->get($audioMensaje->ruta_almacenamiento);

            if ($contenido === null) {
                return [
                    'transcripcion' => null,
                    'error' => 'No pude transcribir el audio porque no encontre el archivo guardado.',
                ];
            }

            return $this->servicioIA->transcribirAudio(
                base64_encode($contenido),
                $this->mimeTypeAudioParaIA($audioMensaje),
                $conversacion
            );
        } catch (Throwable $exception) {
            report($exception);

            return [
                'transcripcion' => null,
                'error' => 'No pude transcribir el audio en este momento. Intenta de nuevo en breve.',
            ];
        }
    }

    private function mimeTypeAudioParaIA(AudioMensaje $audioMensaje): string
    {
        $mimeType = $this->normalizarMimeType($audioMensaje->tipo_mime);

        if ($mimeType !== '') {
            return $this->normalizarMimeTypeAudioParaIA($mimeType);
        }

        $mimeTypeDetectado = Storage::disk('private')->mimeType($audioMensaje->ruta_almacenamiento);

        if (is_string($mimeTypeDetectado)) {
            $mimeType = $this->normalizarMimeType($mimeTypeDetectado);
        }

        return $mimeType !== '' ? $this->normalizarMimeTypeAudioParaIA($mimeType) : 'audio/webm';
    }

    private function normalizarMimeTypeAudioParaIA(string $mimeType): string
    {
        if ($mimeType === 'video/webm') {
            return 'audio/webm';
        }

        return $mimeType;
    }
}
