<?php

namespace App\Jobs\Concerns;

use App\Models\AudioMensaje;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

trait PreparaAudioParaIA
{
    private function leerAudio(AudioMensaje $audioMensaje): string
    {
        if (! Storage::disk('private')->exists($audioMensaje->ruta_almacenamiento)) {
            throw new RuntimeException('No se encontro el archivo de audio guardado.');
        }

        return Storage::disk('private')->get($audioMensaje->ruta_almacenamiento);
    }

    private function mimeTypeAudioParaIA(AudioMensaje $audioMensaje): string
    {
        $mimeType = $this->normalizarMimeTypeAudio($audioMensaje->tipo_mime);

        if ($mimeType === '') {
            $mimeTypeDetectado = Storage::disk('private')->mimeType($audioMensaje->ruta_almacenamiento);
            $mimeType = is_string($mimeTypeDetectado) ? $this->normalizarMimeTypeAudio($mimeTypeDetectado) : '';
        }

        if ($mimeType === 'video/webm') {
            return 'audio/webm';
        }

        return $mimeType !== '' ? $mimeType : 'audio/webm';
    }

    private function normalizarMimeTypeAudio(string $mimeType): string
    {
        $mimeTypeNormalizado = trim(strtolower($mimeType));

        if ($mimeTypeNormalizado === '') {
            return '';
        }

        return trim(explode(';', $mimeTypeNormalizado)[0]);
    }
}
