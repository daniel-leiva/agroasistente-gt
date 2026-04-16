<?php

namespace App\Contracts;

use App\Models\Conversacion;

interface ServicioIA
{
    public function generarRespuesta(string $mensajeUsuario, Conversacion $conversacion): string;
}
