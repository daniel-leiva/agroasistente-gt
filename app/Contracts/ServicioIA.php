<?php

namespace App\Contracts;

use App\Models\Conversacion;

interface ServicioIA
{
    public function generarRespuesta(string $mensajeUsuario, Conversacion $conversacion): string;

    /**
     * @return array{audio_wav: string|null, mime_type: string|null, extension: string|null, error: string|null}
     */
    public function sintetizarAudioRespuesta(string $textoRespuesta, Conversacion $conversacion): array;

    /**
     * @return array{transcripcion: string|null, error: string|null}
     */
    public function transcribirAudio(string $audioBase64, string $mimeType, Conversacion $conversacion): array;

    /**
     * @param  array<int, array{mime_type: string, data: string}>  $imagenesBase64
     * @return array{cultivo_detectado: string|null, problema_detectado: string|null, nivel_confianza: int, nivel_gravedad: string|null, accion_sugerida: string|null, requiere_asesor_humano: bool, respuesta_texto: string}
     */
    public function analizarImagenes(string $mensajeUsuario, Conversacion $conversacion, array $imagenesBase64): array;
}
