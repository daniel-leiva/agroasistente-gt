<?php

namespace App\Jobs;

use App\Contracts\ServicioIA;
use App\Jobs\Concerns\PreparaAudioParaIA;
use App\Models\AudioMensaje;
use App\Models\Mensaje;
use App\Models\ResultadoAnalisisImagen;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class ProcesarImagenAudioMensajeConIA implements ShouldQueue
{
    use PreparaAudioParaIA;
    use Queueable;

    public int $tries = 2;

    public int $timeout = 60;

    public function __construct(
        public readonly int $mensajeUsuarioId,
        public readonly int $audioMensajeId,
        public readonly int $mensajeAsistenteId,
    ) {}

    public function handle(ServicioIA $servicioIA): void
    {
        $mensajeUsuario = Mensaje::with(['conversacion', 'imagenes'])->find($this->mensajeUsuarioId);
        $audioMensaje = AudioMensaje::find($this->audioMensajeId);
        $mensajeAsistente = Mensaje::find($this->mensajeAsistenteId);

        if (! $mensajeUsuario instanceof Mensaje || ! $audioMensaje instanceof AudioMensaje || ! $mensajeAsistente instanceof Mensaje) {
            return;
        }

        try {
            $imagenesBase64 = $this->cargarImagenesBase64($mensajeUsuario);

            if ($imagenesBase64 === []) {
                throw new RuntimeException('No se encontraron imagenes guardadas para analizar.');
            }

            $contenidoOriginal = $mensajeUsuario->contenido;
            [$transcripcion, $errorTranscripcion] = $this->transcribirAudio($servicioIA, $audioMensaje, $mensajeUsuario, $contenidoOriginal);

            if ($transcripcion === null) {
                $this->marcarErrorTranscripcion($mensajeUsuario, $mensajeAsistente, $errorTranscripcion);

                return;
            }

            $contextoAnalisis = $this->contextoAnalisisImagen($contenidoOriginal, $transcripcion);

            try {
                $resultado = $servicioIA->analizarImagenes($contextoAnalisis, $mensajeUsuario->conversacion, $imagenesBase64);
            } catch (Throwable $exception) {
                report($exception);

                $mensajeError = 'Transcribí tu audio, pero no pude completar el análisis de la imagen en este momento. Intenta de nuevo en breve.';

                $this->marcarErrorAnalisis($mensajeUsuario, $mensajeAsistente, $mensajeError);

                return;
            }

            ResultadoAnalisisImagen::updateOrCreate(
                ['mensaje_id' => $mensajeUsuario->id],
                [
                    'cultivo_detectado' => $resultado['cultivo_detectado'],
                    'problema_detectado' => $resultado['problema_detectado'],
                    'nivel_confianza' => $resultado['nivel_confianza'],
                    'nivel_gravedad' => $resultado['nivel_gravedad'],
                    'accion_sugerida' => $resultado['accion_sugerida'],
                    'requiere_asesor_humano' => $resultado['requiere_asesor_humano'],
                    'respuesta_texto' => $resultado['respuesta_texto'],
                ]
            );

            $timestamp = now();

            $mensajeUsuario->update([
                'contenido' => $this->limpiarContenidoUsuarioAlFinalizar($contenidoOriginal),
                'estado_ia' => 'completado',
                'error_ia' => null,
                'procesado_ia_en' => $timestamp,
            ]);

            $mensajeAsistente->update([
                'contenido' => $resultado['respuesta_texto'],
                'estado_ia' => 'completado',
                'error_ia' => null,
                'procesado_ia_en' => $timestamp,
            ]);
        } catch (Throwable $exception) {
            report($exception);

            $mensajeError = 'No pude procesar la imagen y el audio en este momento. Intenta de nuevo en breve.';
            $this->marcarErrorGeneral($mensajeUsuario, $mensajeAsistente, $mensajeError);
        }
    }

    private function limpiarContenidoUsuarioAlFinalizar(string $contenido): string
    {
        $contenido = trim($contenido);

        if ($contenido === 'Imagen y audio adjuntos. Procesamiento pendiente.') {
            return 'Imagen y audio adjuntos.';
        }

        return $contenido;
    }

    public function failed(?Throwable $exception): void
    {
        $mensajeUsuario = Mensaje::find($this->mensajeUsuarioId);
        $mensajeAsistente = Mensaje::find($this->mensajeAsistenteId);

        if (! $mensajeUsuario instanceof Mensaje || ! $mensajeAsistente instanceof Mensaje) {
            return;
        }

        $mensajeError = 'No pude procesar la imagen y el audio en este momento. Intenta de nuevo en breve.';
        $this->marcarErrorGeneral($mensajeUsuario, $mensajeAsistente, $mensajeError);
    }

    /**
     * @return array{0: string|null, 1: string}
     */
    private function transcribirAudio(ServicioIA $servicioIA, AudioMensaje $audioMensaje, Mensaje $mensajeUsuario, string $contenidoOriginal): array
    {
        try {
            $resultadoTranscripcion = $servicioIA->transcribirAudio(
                base64_encode($this->leerAudio($audioMensaje)),
                $this->mimeTypeAudioParaIA($audioMensaje),
                $mensajeUsuario->conversacion
            );
        } catch (Throwable $exception) {
            report($exception);

            $mensajeError = 'No pude procesar la imagen porque el audio no pudo transcribirse. Intenta grabarlo de nuevo con menos ruido.';

            return [null, $mensajeError];
        }

        $transcripcion = $resultadoTranscripcion['transcripcion'];

        if (is_string($transcripcion) && trim($transcripcion) !== '') {
            $transcripcion = trim($transcripcion);

            $audioMensaje->update([
                'transcripcion' => $transcripcion,
            ]);

            return [$transcripcion, ''];
        }

        $mensajeError = is_string($resultadoTranscripcion['error']) && trim($resultadoTranscripcion['error']) !== ''
            ? trim($resultadoTranscripcion['error'])
            : 'No pude procesar la imagen porque el audio no pudo transcribirse. Intenta grabarlo de nuevo con menos ruido.';

        return [null, $mensajeError];
    }

    /**
     * @return array<int, array{mime_type: string, data: string}>
     */
    private function cargarImagenesBase64(Mensaje $mensajeUsuario): array
    {
        $imagenes = [];

        foreach ($mensajeUsuario->imagenes as $imagen) {
            if (! Storage::disk('private')->exists($imagen->ruta_almacenamiento)) {
                continue;
            }

            $imagenes[] = [
                'mime_type' => $imagen->tipo_mime,
                'data' => base64_encode(Storage::disk('private')->get($imagen->ruta_almacenamiento)),
            ];
        }

        return $imagenes;
    }

    private function contextoAnalisisImagen(string $contenidoOriginal, string $transcripcion): string
    {
        $contenidoOriginal = trim($contenidoOriginal);

        if (
            $contenidoOriginal === ''
            || $contenidoOriginal === 'Imagen y audio adjuntos.'
            || $contenidoOriginal === 'Imagen y audio adjuntos. Procesamiento pendiente.'
        ) {
            return 'Transcripcion del audio: '.$transcripcion;
        }

        if (! str_contains($contenidoOriginal, 'Procesamiento pendiente')) {
            return $contenidoOriginal."\n\n".'Transcripcion del audio: '.$transcripcion;
        }

        return 'Transcripcion del audio: '.$transcripcion;
    }

    private function marcarErrorTranscripcion(Mensaje $mensajeUsuario, Mensaje $mensajeAsistente, string $mensajeError): void
    {
        $timestamp = now();

        $mensajeUsuario->update([
            'contenido' => $this->limpiarContenidoUsuarioAlFinalizar($mensajeUsuario->contenido),
            'estado_ia' => 'error',
            'error_ia' => $mensajeError,
            'procesado_ia_en' => $timestamp,
        ]);

        $mensajeAsistente->update([
            'contenido' => $mensajeError,
            'estado_ia' => 'error',
            'error_ia' => $mensajeError,
            'procesado_ia_en' => $timestamp,
        ]);
    }

    private function marcarErrorAnalisis(Mensaje $mensajeUsuario, Mensaje $mensajeAsistente, string $mensajeError): void
    {
        $timestamp = now();

        $mensajeUsuario->update([
            'contenido' => $this->limpiarContenidoUsuarioAlFinalizar($mensajeUsuario->contenido),
            'estado_ia' => 'error',
            'error_ia' => $mensajeError,
            'procesado_ia_en' => $timestamp,
        ]);

        $mensajeAsistente->update([
            'contenido' => $mensajeError,
            'estado_ia' => 'error',
            'error_ia' => $mensajeError,
            'procesado_ia_en' => $timestamp,
        ]);
    }

    private function marcarErrorGeneral(Mensaje $mensajeUsuario, Mensaje $mensajeAsistente, string $mensajeError): void
    {
        $timestamp = now();

        $mensajeUsuario->update([
            'contenido' => $this->limpiarContenidoUsuarioAlFinalizar($mensajeUsuario->contenido),
            'estado_ia' => 'error',
            'error_ia' => $mensajeError,
            'procesado_ia_en' => $timestamp,
        ]);

        $mensajeAsistente->update([
            'contenido' => $mensajeError,
            'estado_ia' => 'error',
            'error_ia' => $mensajeError,
            'procesado_ia_en' => $timestamp,
        ]);
    }
}
