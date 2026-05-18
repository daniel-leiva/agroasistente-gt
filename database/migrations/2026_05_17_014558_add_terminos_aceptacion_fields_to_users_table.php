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
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('terminos_aceptados_en')->nullable()->after('remember_token');
            $table->string('terminos_version')->nullable()->after('terminos_aceptados_en');
            $table->string('terminos_aceptados_ip', 45)->nullable()->after('terminos_version');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'terminos_aceptados_en',
                'terminos_version',
                'terminos_aceptados_ip',
            ]);
        });
    }
};
