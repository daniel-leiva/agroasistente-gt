<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ImagenMensaje extends Model
{
    protected $table = 'imagenes_mensajes';

    protected $fillable = [
        'mensaje_id',
        'ruta_almacenamiento',
        'nombre_original',
        'tipo_mime',
        'tamano_bytes',
    ];

    public function mensaje(): BelongsTo
    {
        return $this->belongsTo(Mensaje::class, 'mensaje_id');
    }
}
