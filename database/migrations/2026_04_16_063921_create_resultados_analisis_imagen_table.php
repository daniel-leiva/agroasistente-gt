<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('resultados_analisis_imagen', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mensaje_id')->constrained('mensajes')->cascadeOnDelete();
            $table->string('cultivo_detectado')->nullable();
            $table->string('problema_detectado')->nullable();
            $table->unsignedTinyInteger('nivel_confianza')->default(0)->comment('0-100');
            $table->string('nivel_gravedad')->nullable()->comment('bajo, medio, alto');
            $table->text('accion_sugerida')->nullable();
            $table->boolean('requiere_asesor_humano')->default(false);
            $table->text('respuesta_texto');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('resultados_analisis_imagen');
    }
};
