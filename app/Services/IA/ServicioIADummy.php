<?php

namespace App\Services\IA;

use App\Contracts\ServicioIA;
use App\Models\Conversacion;

class ServicioIADummy implements ServicioIA
{
    public function generarRespuesta(string $mensajeUsuario, Conversacion $conversacion): string
    {
        return 'Recibí tu consulta: "'.mb_strimwidth($mensajeUsuario, 0, 80, '...').'". Pronto integraré la IA agrícola.';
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
