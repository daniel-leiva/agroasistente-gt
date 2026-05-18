<?php

use App\Models\Conversacion;
use App\Models\Mensaje;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('los mensajes se muestran en orden estable por created_at e id', function () {
    $user = User::factory()->create();
    $conversacion = Conversacion::factory()->create(['user_id' => $user->id]);

    $ahora = now();

    // Creamos varios mensajes con la misma marca de tiempo exacta
    $m1 = Mensaje::create([
        'conversacion_id' => $conversacion->id,
        'user_id' => $user->id,
        'rol' => 'usuario',
        'contenido' => 'Primero',
        'created_at' => $ahora,
    ]);

    $m2 = Mensaje::create([
        'conversacion_id' => $conversacion->id,
        'user_id' => null,
        'rol' => 'asistente',
        'contenido' => 'Segundo',
        'created_at' => $ahora,
    ]);

    $m3 = Mensaje::create([
        'conversacion_id' => $conversacion->id,
        'user_id' => $user->id,
        'rol' => 'usuario',
        'contenido' => 'Tercero',
        'created_at' => $ahora,
    ]);

    $this->actingAs($user)
        ->get("/conversaciones/{$conversacion->id}")
        ->assertInertia(fn ($page) => $page
            ->has('conversacion.mensajes', 3)
            ->where('conversacion.mensajes.0.id', $m1->id)
            ->where('conversacion.mensajes.1.id', $m2->id)
            ->where('conversacion.mensajes.2.id', $m3->id)
        );
});
