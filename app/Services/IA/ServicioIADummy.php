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
}
