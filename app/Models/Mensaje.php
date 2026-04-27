<?php

namespace App\Models;

use Database\Factories\MensajeFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Mensaje extends Model
{
    /** @use HasFactory<MensajeFactory> */
    use HasFactory;

    protected $table = 'mensajes';

    protected $fillable = [
        'conversacion_id',
        'user_id',
        'rol',
        'contenido',
    ];

    public function conversacion(): BelongsTo
    {
        return $this->belongsTo(Conversacion::class, 'conversacion_id');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function imagenes(): HasMany
    {
        return $this->hasMany(ImagenMensaje::class, 'mensaje_id');
    }

    public function audios(): HasMany
    {
        return $this->hasMany(AudioMensaje::class, 'mensaje_id');
    }

    public function resultadoAnalisis(): HasOne
    {
        return $this->hasOne(ResultadoAnalisisImagen::class, 'mensaje_id');
    }
}
