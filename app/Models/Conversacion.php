<?php

namespace App\Models;

use App\Enums\EstadoConversacion;
use Database\Factories\ConversacionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Conversacion extends Model
{
    /** @use HasFactory<ConversacionFactory> */
    use HasFactory;

    protected $table = 'conversaciones';

    protected $fillable = [
        'user_id',
        'titulo',
        'estado',
    ];

    protected function casts(): array
    {
        return [
            'estado' => EstadoConversacion::class,
        ];
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function mensajes(): HasMany
    {
        return $this->hasMany(Mensaje::class, 'conversacion_id');
    }
}
