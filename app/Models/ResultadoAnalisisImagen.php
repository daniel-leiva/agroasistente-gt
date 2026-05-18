<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ResultadoAnalisisImagen extends Model
{
    protected $table = 'resultados_analisis_imagen';

    protected $fillable = [
        'mensaje_id',
        'cultivo_detectado',
        'problema_detectado',
        'nivel_confianza',
        'nivel_gravedad',
        'accion_sugerida',
        'requiere_asesor_humano',
        'respuesta_texto',
    ];

    protected function casts(): array
    {
        return [
            'nivel_confianza' => 'integer',
            'requiere_asesor_humano' => 'boolean',
        ];
    }

    public function mensaje(): BelongsTo
    {
        return $this->belongsTo(Mensaje::class, 'mensaje_id');
    }
}
