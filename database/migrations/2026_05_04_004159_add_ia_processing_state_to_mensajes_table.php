<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('mensajes', function (Blueprint $table) {
            $table->string('estado_ia', 20)->default('completado')->index();
            $table->text('error_ia')->nullable();
            $table->timestamp('procesado_ia_en')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('mensajes', function (Blueprint $table) {
            $table->dropColumn([
                'estado_ia',
                'error_ia',
                'procesado_ia_en',
            ]);
        });
    }
};
