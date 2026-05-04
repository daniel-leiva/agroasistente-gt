<?php

use App\Contracts\ServicioIA;
use App\Models\Conversacion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

test('usuario puede crear una conversacion', function () {
    $user = User::factory()->create();
    $token = 'test-token';

    $this->withSession(['_token' => $token])
        ->actingAs($user)
        ->post('/conversaciones', ['_token' => $token])
        ->assertRedirect();

    expect($user->conversaciones()->count())->toBe(1);
});

test('usuario no puede ver conversacion de otro usuario', function () {
    $user = User::factory()->create();
    $otra = User::factory()->create();
    $conversacion = Conversacion::factory()->create(['user_id' => $otra->id]);

    $this->actingAs($user)
        ->get("/conversaciones/{$conversacion->id}")
        ->assertForbidden();
});

test('enviar mensaje crea mensaje del usuario y respuesta del asistente', function () {
    config()->set('ia.gemini.api_key', 'gemini-test-key');
    config()->set('ia.gemini.modelo', 'gemini-test-model');
    config()->set('ia.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta');

    Http::preventStrayRequests();
    Http::fake([
        'https://generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [
                [
                    'content' => [
                        'parts' => [
                            ['text' => 'Parece dano de insectos masticadores. Revisa el enves de las hojas y el nivel de infestacion antes de aplicar control.'],
                        ],
                    ],
                ],
            ],
        ]),
    ]);

    $user = User::factory()->create();
    $conversacion = Conversacion::factory()->create(['user_id' => $user->id]);
    $token = 'test-token';

    $this->withSession(['_token' => $token])
        ->actingAs($user)
        ->post("/conversaciones/{$conversacion->id}/mensajes", [
            '_token' => $token,
            'contenido' => 'Tengo plagas en mi maiz',
        ])
        ->assertRedirect();

    $mensajes = $conversacion->mensajes()->oldest()->get();

    expect($mensajes)->toHaveCount(2)
        ->and($mensajes[0]->rol)->toBe('usuario')
        ->and($mensajes[0]->contenido)->toBe('Tengo plagas en mi maiz')
        ->and($mensajes[0]->user_id)->toBe($user->id)
        ->and($mensajes[1]->rol)->toBe('asistente')
        ->and($mensajes[1]->user_id)->toBeNull()
        ->and($mensajes[1]->contenido)->toContain('Revisa el enves')
        ->and($mensajes[1]->estado_ia)->toBe('completado')
        ->and($mensajes[1]->error_ia)->toBeNull();
});

test('texto normal con fallo de proveedor guarda error consistente en asistente', function () {
    $servicioMock = Mockery::mock(ServicioIA::class);
    $servicioMock->shouldReceive('generarRespuesta')
        ->once()
        ->andReturn('El servicio de IA no respondió a tiempo o está temporalmente inestable. Intenta de nuevo en breve.');
    $servicioMock->shouldNotReceive('transcribirAudio');
    $servicioMock->shouldNotReceive('analizarImagenes');
    $this->app->instance(ServicioIA::class, $servicioMock);

    $user = User::factory()->create();
    $conversacion = Conversacion::factory()->create(['user_id' => $user->id]);
    $token = 'test-token';

    $this->withSession(['_token' => $token])
        ->actingAs($user)
        ->post("/conversaciones/{$conversacion->id}/mensajes", [
            '_token' => $token,
            'contenido' => 'ME PODRIAS INDICAR QUE MEDICINA USAR',
        ])
        ->assertRedirect();

    $mensajes = $conversacion->mensajes()->oldest()->get();

    expect($mensajes)->toHaveCount(2)
        ->and($mensajes[0]->rol)->toBe('usuario')
        ->and($mensajes[0]->contenido)->toBe('ME PODRIAS INDICAR QUE MEDICINA USAR')
        ->and($mensajes[0]->estado_ia)->toBe('completado')
        ->and($mensajes[1]->rol)->toBe('asistente')
        ->and($mensajes[1]->estado_ia)->toBe('error')
        ->and($mensajes[1]->error_ia)->toBe('El servicio de IA no respondió a tiempo o está temporalmente inestable. Intenta de nuevo en breve.')
        ->and($mensajes[1]->contenido)->toBe('El servicio de IA no respondió a tiempo o está temporalmente inestable. Intenta de nuevo en breve.');
});

test('usuario no puede enviar mensaje a conversacion ajena', function () {
    $user = User::factory()->create();
    $otra = User::factory()->create();
    $conversacion = Conversacion::factory()->create(['user_id' => $otra->id]);
    $token = 'test-token';

    $this->withSession(['_token' => $token])
        ->actingAs($user)
        ->post("/conversaciones/{$conversacion->id}/mensajes", [
            '_token' => $token,
            'contenido' => 'Intento de acceso',
        ])
        ->assertForbidden();
});

test('mensaje sin contenido ni imagenes devuelve error', function () {
    $user = User::factory()->create();
    $conversacion = Conversacion::factory()->create(['user_id' => $user->id]);
    $token = 'test-token';

    $this->withSession(['_token' => $token])
        ->actingAs($user)
        ->post("/conversaciones/{$conversacion->id}/mensajes", [
            '_token' => $token,
            'contenido' => '',
        ])
        ->assertSessionHasErrors('contenido');
});
