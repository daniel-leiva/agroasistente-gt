<?php

use App\Models\Conversacion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

test('usuario puede crear una conversación', function () {
    $user = User::factory()->create();

    actingAs($user)
        ->post('/conversaciones')
        ->assertRedirect();

    expect($user->conversaciones()->count())->toBe(1);
});

test('usuario no puede ver conversación de otro usuario', function () {
    $user = User::factory()->create();
    $otra = User::factory()->create();
    $conversacion = Conversacion::factory()->for($otra, 'usuario')->create();

    actingAs($user)
        ->get("/conversaciones/{$conversacion->id}")
        ->assertForbidden();
});

test('enviar mensaje crea mensaje del usuario y respuesta del asistente', function () {
    $user = User::factory()->create();
    $conversacion = Conversacion::factory()->for($user, 'usuario')->create();

    actingAs($user)
        ->post("/conversaciones/{$conversacion->id}/mensajes", [
            'contenido' => 'Tengo plagas en mi maíz',
        ])
        ->assertRedirect();

    $mensajes = $conversacion->mensajes()->oldest()->get();

    expect($mensajes)->toHaveCount(2)
        ->and($mensajes[0]->rol)->toBe('usuario')
        ->and($mensajes[0]->contenido)->toBe('Tengo plagas en mi maíz')
        ->and($mensajes[0]->user_id)->toBe($user->id)
        ->and($mensajes[1]->rol)->toBe('asistente')
        ->and($mensajes[1]->user_id)->toBeNull();
});

test('usuario no puede enviar mensaje a conversación ajena', function () {
    $user = User::factory()->create();
    $otra = User::factory()->create();
    $conversacion = Conversacion::factory()->for($otra, 'usuario')->create();

    actingAs($user)
        ->post("/conversaciones/{$conversacion->id}/mensajes", [
            'contenido' => 'Intento de acceso',
        ])
        ->assertForbidden();
});

test('contenido vacío falla validación', function () {
    $user = User::factory()->create();
    $conversacion = Conversacion::factory()->for($user, 'usuario')->create();

    actingAs($user)
        ->post("/conversaciones/{$conversacion->id}/mensajes", [
            'contenido' => '',
        ])
        ->assertSessionHasErrors('contenido');
});
