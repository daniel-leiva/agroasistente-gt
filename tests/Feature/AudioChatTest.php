<?php

use App\Contracts\ServicioIA;
use App\Models\Conversacion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

test('usuario puede enviar audio adjunto al chat sin invocar ia cuando no hay texto ni imagen', function () {
    Storage::fake('private');

    $servicioMock = Mockery::mock(ServicioIA::class);
    $servicioMock->shouldNotReceive('generarRespuesta');
    $servicioMock->shouldNotReceive('analizarImagenes');
    $this->app->instance(ServicioIA::class, $servicioMock);

    $user = User::factory()->create();
    $conversacion = Conversacion::factory()->create(['user_id' => $user->id]);
    $token = 'test-token';
    $audio = UploadedFile::fake()->create('consulta.webm', 200, 'audio/webm');

    $this->withSession(['_token' => $token])
        ->actingAs($user)
        ->post("/conversaciones/{$conversacion->id}/mensajes", [
            '_token' => $token,
            'contenido' => '',
            'audio' => $audio,
        ])
        ->assertRedirect();

    $mensajes = $conversacion->mensajes()->oldest()->get();

    expect($mensajes)->toHaveCount(1)
        ->and($mensajes[0]->rol)->toBe('usuario')
        ->and($mensajes[0]->contenido)->toContain('Audio adjunto');

    $audioGuardado = $mensajes[0]->audios()->first();

    expect($audioGuardado)->not->toBeNull()
        ->and($audioGuardado->nombre_original)->toBe('consulta.webm')
        ->and($audioGuardado->tipo_mime)->toContain('audio');

    Storage::disk('private')->assertExists($audioGuardado->ruta_almacenamiento);
});

test('audio grabado con mime type que incluye codecs es aceptado', function () {
    Storage::fake('private');

    $servicioMock = Mockery::mock(ServicioIA::class);
    $servicioMock->shouldNotReceive('generarRespuesta');
    $servicioMock->shouldNotReceive('analizarImagenes');
    $this->app->instance(ServicioIA::class, $servicioMock);

    $user = User::factory()->create();
    $conversacion = Conversacion::factory()->create(['user_id' => $user->id]);
    $token = 'test-token';
    $audio = UploadedFile::fake()->create('consulta.webm', 200, 'audio/webm;codecs=opus');

    $this->withSession(['_token' => $token])
        ->actingAs($user)
        ->post("/conversaciones/{$conversacion->id}/mensajes", [
            '_token' => $token,
            'contenido' => '',
            'audio' => $audio,
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $mensajeUsuario = $conversacion->mensajes()->oldest()->first();

    expect($mensajeUsuario)->not->toBeNull()
        ->and($mensajeUsuario->rol)->toBe('usuario')
        ->and($mensajeUsuario->contenido)->toContain('Audio adjunto')
        ->and($mensajeUsuario->audios()->count())->toBe(1)
        ->and($conversacion->mensajes()->count())->toBe(1);
});

test('audio con tipo no permitido es rechazado por validacion', function () {
    Storage::fake('private');

    $user = User::factory()->create();
    $conversacion = Conversacion::factory()->create(['user_id' => $user->id]);
    $token = 'test-token';
    $archivoInvalido = UploadedFile::fake()->create('documento.pdf', 100, 'application/pdf');

    $this->withSession(['_token' => $token])
        ->actingAs($user)
        ->post("/conversaciones/{$conversacion->id}/mensajes", [
            '_token' => $token,
            'audio' => $archivoInvalido,
        ])
        ->assertSessionHasErrors('audio');

    expect($conversacion->mensajes()->count())->toBe(0);
});

test('texto con audio mantiene respuesta del asistente y guarda adjunto', function () {
    Storage::fake('private');

    $servicioMock = Mockery::mock(ServicioIA::class);
    $servicioMock->shouldReceive('generarRespuesta')->once()->andReturn('Respuesta para texto con audio.');
    $servicioMock->shouldNotReceive('analizarImagenes');
    $this->app->instance(ServicioIA::class, $servicioMock);

    $user = User::factory()->create();
    $conversacion = Conversacion::factory()->create(['user_id' => $user->id]);
    $token = 'test-token';
    $audio = UploadedFile::fake()->create('consulta.ogg', 180, 'audio/ogg');

    $this->withSession(['_token' => $token])
        ->actingAs($user)
        ->post("/conversaciones/{$conversacion->id}/mensajes", [
            '_token' => $token,
            'contenido' => 'Tengo dudas en mi cultivo',
            'audio' => $audio,
        ])
        ->assertRedirect();

    $mensajes = $conversacion->mensajes()->oldest()->get();

    expect($mensajes)->toHaveCount(2)
        ->and($mensajes[0]->audios()->count())->toBe(1)
        ->and($mensajes[1]->rol)->toBe('asistente');
});

test('acceder a audio de otra persona devuelve 403', function () {
    Storage::fake('private');

    $propietario = User::factory()->create();
    $intruso = User::factory()->create();
    $conversacion = Conversacion::factory()->create(['user_id' => $propietario->id]);

    $mensaje = $conversacion->mensajes()->create([
        'user_id' => $propietario->id,
        'rol' => 'usuario',
        'contenido' => 'audio',
    ]);

    $archivoAudio = UploadedFile::fake()->create('consulta.webm', 160, 'audio/webm');
    $ruta = $archivoAudio->store('audios_chat', 'private');

    $audioMensaje = $mensaje->audios()->create([
        'ruta_almacenamiento' => $ruta,
        'nombre_original' => 'consulta.webm',
        'tipo_mime' => 'audio/webm',
        'tamano_bytes' => 1024,
        'duracion_segundos' => null,
    ]);

    $this->actingAs($intruso)
        ->get("/audios/{$audioMensaje->id}")
        ->assertForbidden();
});
