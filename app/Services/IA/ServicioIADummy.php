<?php

namespace App\Services\IA;

use App\Contracts\ServicioIA;
use App\Models\Conversacion;

class ServicioIADummy implements ServicioIA
{
    public function generarRespuesta(string $mensajeUsuario, Conversacion $conversacion): string
    {
        return 'Recibi tu consulta: "'.mb_strimwidth($mensajeUsuario, 0, 80, '...').'". Pronto integrare la IA agricola.';
    }

    /**
     * @return array{audio_wav: string|null, mime_type: string|null, extension: string|null, error: string|null}
     */
    public function sintetizarAudioRespuesta(string $textoRespuesta, Conversacion $conversacion): array
    {
        return [
            'audio_wav' => null,
            'mime_type' => null,
            'extension' => null,
            'error' => 'La sintesis de audio aun no esta disponible en el modo de prueba.',
        ];
    }

    /**
     * @return array{transcripcion: string|null, error: string|null}
     */
    public function transcribirAudio(string $audioBase64, string $mimeType, Conversacion $conversacion): array
    {
        return [
            'transcripcion' => null,
            'error' => 'La transcripcion de audio aun no esta disponible en el modo de prueba.',
        ];
    }
}
