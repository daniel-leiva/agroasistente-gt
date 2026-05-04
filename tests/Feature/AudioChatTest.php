<?php

use App\Contracts\ServicioIA;
use App\Models\Conversacion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

test('audio solo genera transcripcion y respuesta textual', function () {
    Storage::fake('private');

    $servicioMock = Mockery::mock(ServicioIA::class);
    $servicioMock->shouldReceive('transcribirAudio')
        ->once()
        ->with(Mockery::on(fn (string $audioBase64): bool => base64_decode($audioBase64, true) !== false), Mockery::type('string'), Mockery::type(Conversacion::class))
        ->andReturn([
            'transcripcion' => 'Mi maiz tiene manchas en las hojas',
            'error' => null,
        ]);
    $servicioMock->shouldReceive('generarRespuesta')
        ->once()
        ->with('Mi maiz tiene manchas en las hojas', Mockery::type(Conversacion::class))
        ->andReturn('Probablemente es un problema foliar. Revisa el enves de las hojas.');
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

    expect($mensajes)->toHaveCount(2)
        ->and($mensajes[0]->rol)->toBe('usuario')
        ->and($mensajes[0]->contenido)->toContain('Transcripcion del audio')
        ->and($mensajes[0]->contenido)->toContain('Mi maiz tiene manchas')
        ->and($mensajes[1]->rol)->toBe('asistente')
        ->and($mensajes[1]->contenido)->toContain('problema foliar');

    $audioGuardado = $mensajes[0]->audios()->first();

    expect($audioGuardado)->not->toBeNull()
        ->and($audioGuardado->nombre_original)->toBe('consulta.webm')
        ->and($audioGuardado->tipo_mime)->toContain('audio');

    Storage::disk('private')->assertExists($audioGuardado->ruta_almacenamiento);
});

test('audio grabado con mime type que incluye codecs es aceptado', function () {
    Storage::fake('private');

    $servicioMock = Mockery::mock(ServicioIA::class);
    $servicioMock->shouldReceive('transcribirAudio')
        ->once()
        ->andReturn([
            'transcripcion' => 'Consulta sobre frijol',
            'error' => null,
        ]);
    $servicioMock->shouldReceive('generarRespuesta')
        ->once()
        ->with('Consulta sobre frijol', Mockery::type(Conversacion::class))
        ->andReturn('Respuesta a la transcripcion.');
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
        ->and($mensajeUsuario->contenido)->toContain('Transcripcion del audio')
        ->and($mensajeUsuario->audios()->count())->toBe(1)
        ->and($conversacion->mensajes()->count())->toBe(2);
});

test('audio guardado como video webm se envia a gemini como audio webm', function () {
    Storage::fake('private');

    $servicioMock = Mockery::mock(ServicioIA::class);
    $servicioMock->shouldReceive('transcribirAudio')
        ->once()
        ->with(
            Mockery::on(fn (string $audioBase64): bool => base64_decode($audioBase64, true) !== false),
            'audio/webm',
            Mockery::type(Conversacion::class)
        )
        ->andReturn([
            'transcripcion' => 'Mi cafe tiene hojas amarillas',
            'error' => null,
        ]);
    $servicioMock->shouldReceive('generarRespuesta')
        ->once()
        ->with('Mi cafe tiene hojas amarillas', Mockery::type(Conversacion::class))
        ->andReturn('Respuesta basada en audio webm.');
    $servicioMock->shouldNotReceive('analizarImagenes');
    $this->app->instance(ServicioIA::class, $servicioMock);

    $user = User::factory()->create();
    $conversacion = Conversacion::factory()->create(['user_id' => $user->id]);
    $token = 'test-token';
    $audio = UploadedFile::fake()->create('consulta.webm', 200, 'video/webm');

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
    $audioGuardado = $mensajeUsuario->audios()->first();

    expect($audioGuardado)->not->toBeNull()
        ->and($audioGuardado->tipo_mime)->toBe('video/webm')
        ->and($conversacion->mensajes()->count())->toBe(2);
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
    $servicioMock->shouldReceive('generarRespuesta')
        ->once()
        ->with('Tengo dudas en mi cultivo', Mockery::type(Conversacion::class))
        ->andReturn('Respuesta para texto con audio.');
    $servicioMock->shouldNotReceive('transcribirAudio');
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

test('audio con texto prioriza texto escrito para la respuesta ia', function () {
    Storage::fake('private');

    $servicioMock = Mockery::mock(ServicioIA::class);
    $servicioMock->shouldReceive('generarRespuesta')
        ->once()
        ->with('El frijol tiene hojas amarillas', Mockery::type(Conversacion::class))
        ->andReturn('Respuesta basada en el texto escrito.');
    $servicioMock->shouldNotReceive('transcribirAudio');
    $servicioMock->shouldNotReceive('analizarImagenes');
    $this->app->instance(ServicioIA::class, $servicioMock);

    $user = User::factory()->create();
    $conversacion = Conversacion::factory()->create(['user_id' => $user->id]);
    $token = 'test-token';
    $audio = UploadedFile::fake()->create('nota.webm', 120, 'audio/webm');

    $this->withSession(['_token' => $token])
        ->actingAs($user)
        ->post("/conversaciones/{$conversacion->id}/mensajes", [
            '_token' => $token,
            'contenido' => 'El frijol tiene hojas amarillas',
            'audio' => $audio,
        ])
        ->assertRedirect();

    $mensajes = $conversacion->mensajes()->oldest()->get();

    expect($mensajes)->toHaveCount(2)
        ->and($mensajes[0]->contenido)->toBe('El frijol tiene hojas amarillas')
        ->and($mensajes[0]->audios()->count())->toBe(1)
        ->and($mensajes[1]->contenido)->toBe('Respuesta basada en el texto escrito.');
});

test('audio con imagen mantiene analisis de imagen y conserva audio', function () {
    Storage::fake('private');

    $servicioMock = Mockery::mock(ServicioIA::class);
    $servicioMock->shouldReceive('analizarImagenes')
        ->once()
        ->andReturn([
            'cultivo_detectado' => 'maiz',
            'problema_detectado' => 'Mancha foliar',
            'nivel_confianza' => 76,
            'nivel_gravedad' => 'medio',
            'accion_sugerida' => 'Revisar avance del dano.',
            'requiere_asesor_humano' => false,
            'respuesta_texto' => 'Se observa posible mancha foliar en maiz.',
        ]);
    $servicioMock->shouldNotReceive('transcribirAudio');
    $servicioMock->shouldNotReceive('generarRespuesta');
    $this->app->instance(ServicioIA::class, $servicioMock);

    $user = User::factory()->create();
    $conversacion = Conversacion::factory()->create(['user_id' => $user->id]);
    $token = 'test-token';
    $audio = UploadedFile::fake()->create('contexto.webm', 120, 'audio/webm');
    $imagen = UploadedFile::fake()->image('planta.jpg', 200, 200);

    $this->withSession(['_token' => $token])
        ->actingAs($user)
        ->post("/conversaciones/{$conversacion->id}/mensajes", [
            '_token' => $token,
            'contenido' => '',
            'audio' => $audio,
            'imagenes' => [$imagen],
        ])
        ->assertRedirect();

    $mensajes = $conversacion->mensajes()->oldest()->get();
    $mensajeUsuario = $mensajes[0];

    expect($mensajes)->toHaveCount(2)
        ->and($mensajeUsuario->contenido)->toBe('Imagen adjunta para analisis.')
        ->and($mensajeUsuario->audios()->count())->toBe(1)
        ->and($mensajeUsuario->imagenes()->count())->toBe(1)
        ->and($mensajeUsuario->resultadoAnalisis)->not->toBeNull()
        ->and($mensajes[1]->contenido)->toBe('Se observa posible mancha foliar en maiz.');
});

test('error de transcripcion no rompe guardado de audio ni flujo de chat', function () {
    Storage::fake('private');

    $servicioMock = Mockery::mock(ServicioIA::class);
    $servicioMock->shouldReceive('transcribirAudio')
        ->once()
        ->andReturn([
            'transcripcion' => null,
            'error' => 'No pude transcribir el audio porque Gemini devolvio un error. Intenta de nuevo en breve.',
        ]);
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
    $audioGuardado = $mensajes[0]->audios()->first();

    expect($mensajes)->toHaveCount(2)
        ->and($mensajes[0]->contenido)->toContain('No pude transcribir el audio')
        ->and($mensajes[1]->rol)->toBe('asistente')
        ->and($mensajes[1]->contenido)->toContain('No pude transcribir el audio')
        ->and($audioGuardado)->not->toBeNull();

    Storage::disk('private')->assertExists($audioGuardado->ruta_almacenamiento);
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
