<?php

namespace App\Http\Controllers;

use App\Contracts\ServicioIA;
use App\Enums\EstadoConversacion;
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
                    $query->oldest()->with(['imagenes', 'resultadoAnalisis']);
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
        ]);

        $contenido = trim((string) ($validated['contenido'] ?? ''));
        $archivosImagenes = $request->file('imagenes', []);

        if ($contenido === '' && empty($archivosImagenes)) {
            return back()->withErrors(['contenido' => 'Escribe un mensaje o adjunta al menos una imagen.']);
        }

        $rutasImagenesGuardadas = [];

        try {
            DB::transaction(function () use ($request, $conversacion, $contenido, $archivosImagenes, &$rutasImagenesGuardadas): void {
                $mensajeUsuario = $conversacion->mensajes()->create([
                    'user_id' => $request->user()->id,
                    'rol' => 'usuario',
                    'contenido' => $contenido !== '' ? $contenido : 'Imagen adjunta para análisis.',
                ]);

                $imagenesGuardadas = $this->guardarImagenes($mensajeUsuario->id, $archivosImagenes, $rutasImagenesGuardadas);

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
                } else {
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
