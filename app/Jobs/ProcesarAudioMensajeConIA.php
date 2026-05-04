<?php

namespace App\Jobs;

use App\Contracts\ServicioIA;
use App\Jobs\Concerns\PreparaAudioParaIA;
use App\Models\AudioMensaje;
use App\Models\Mensaje;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class ProcesarAudioMensajeConIA implements ShouldQueue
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
        $mensajeUsuario = Mensaje::with('conversacion')->find($this->mensajeUsuarioId);
        $audioMensaje = AudioMensaje::find($this->audioMensajeId);
        $mensajeAsistente = Mensaje::find($this->mensajeAsistenteId);

        if (! $mensajeUsuario instanceof Mensaje || ! $audioMensaje instanceof AudioMensaje || ! $mensajeAsistente instanceof Mensaje) {
            return;
        }

        try {
            $contenidoAudio = $this->leerAudio($audioMensaje);
            $resultadoTranscripcion = $servicioIA->transcribirAudio(
                base64_encode($contenidoAudio),
                $this->mimeTypeAudioParaIA($audioMensaje),
                $mensajeUsuario->conversacion
            );

            $transcripcion = $resultadoTranscripcion['transcripcion'];

            if (! is_string($transcripcion) || trim($transcripcion) === '') {
                $mensajeError = is_string($resultadoTranscripcion['error']) && trim($resultadoTranscripcion['error']) !== ''
                    ? trim($resultadoTranscripcion['error'])
                    : 'No pude transcribir el audio. Intenta grabarlo de nuevo con menos ruido.';

                $this->marcarError($mensajeUsuario, $mensajeAsistente, $mensajeError);

                return;
            }

            $transcripcion = trim($transcripcion);
 
            $audioMensaje->update([
                'transcripcion' => $transcripcion,
            ]);
 
            $mensajeUsuario->update([
                'contenido' => $this->limpiarContenidoUsuario($mensajeUsuario->contenido),
                'estado_ia' => 'completado',
                'error_ia' => null,
                'procesado_ia_en' => now(),
            ]);

            try {
                $respuesta = $servicioIA->generarRespuesta($transcripcion, $mensajeUsuario->conversacion);
                $mensajeAsistente->update([
                    'contenido' => $respuesta,
                    'estado_ia' => 'completado',
                    'error_ia' => null,
                    'procesado_ia_en' => now(),
                ]);
            } catch (Throwable $exception) {
                report($exception);

                $mensajeError = 'Ya transcribi tu audio, pero no pude completar la respuesta del asistente en este momento. Intenta de nuevo en breve.';

                $mensajeAsistente->update([
                    'contenido' => $mensajeError,
                    'estado_ia' => 'error',
                    'error_ia' => $mensajeError,
                    'procesado_ia_en' => now(),
                ]);
            }
        } catch (Throwable $exception) {
            report($exception);

            $mensajeError = 'No pude procesar el audio en este momento. Intenta de nuevo en breve.';
            $this->marcarError($mensajeUsuario, $mensajeAsistente, $mensajeError);
        }
    }

    public function failed(?Throwable $exception): void
    {
        $mensajeUsuario = Mensaje::find($this->mensajeUsuarioId);
        $mensajeAsistente = Mensaje::find($this->mensajeAsistenteId);

        if (! $mensajeUsuario instanceof Mensaje || ! $mensajeAsistente instanceof Mensaje) {
            return;
        }

        $mensajeError = 'No pude procesar el audio en este momento. Intenta de nuevo en breve.';
        $this->marcarError($mensajeUsuario, $mensajeAsistente, $mensajeError);
    }

    private function marcarError(Mensaje $mensajeUsuario, Mensaje $mensajeAsistente, string $mensajeError): void
    {
        $timestamp = now();

        $mensajeUsuario->update([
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

    private function limpiarContenidoUsuario(string $contenido): string
    {
        $contenido = trim($contenido);

        if ($contenido === 'Audio adjunto. Transcripcion pendiente.') {
            return 'Audio adjunto.';
        }

        return $contenido;
    }
}
