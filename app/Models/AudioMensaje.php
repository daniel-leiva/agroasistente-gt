<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AudioMensaje extends Model
{
    protected $table = 'audios_mensajes';

    protected $fillable = [
        'mensaje_id',
        'ruta_almacenamiento',
        'nombre_original',
        'tipo_mime',
        'tamano_bytes',
        'duracion_segundos',
        'transcripcion',
    ];

    protected $hidden = [
        'transcripcion',
    ];

    public function mensaje(): BelongsTo
    {
        return $this->belongsTo(Mensaje::class, 'mensaje_id');
    }
}
