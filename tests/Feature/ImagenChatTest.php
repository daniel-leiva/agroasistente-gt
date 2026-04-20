<?php

use App\Contracts\ServicioIA;
use App\Models\Conversacion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

test('usuario puede enviar imagen adjunta al chat', function () {
    Storage::fake('private');

    $servicioMock = Mockery::mock(ServicioIA::class);
    $servicioMock->shouldReceive('analizarImagenes')->once()->andReturn([
        'cultivo_detectado' => 'Sandia',
        'problema_detectado' => 'Tizón tardío',
        'nivel_confianza' => 78,
        'nivel_gravedad' => 'medio',
        'accion_sugerida' => 'Aplica fungicida cúprico.',
        'requiere_asesor_humano' => false,
        'respuesta_texto' => 'Se observa probable tizón tardío en sandia. Aplica fungicida cúprico.',
    ]);
    $this->app->instance(ServicioIA::class, $servicioMock);

    $user = User::factory()->create();
    $conversacion = Conversacion::factory()->create(['user_id' => $user->id]);
    $token = 'test-token';
    $imagen = UploadedFile::fake()->image('planta.jpg', 200, 200);

    $this->withSession(['_token' => $token])
        ->actingAs($user)
        ->post("/conversaciones/{$conversacion->id}/mensajes", [
            '_token' => $token,
            'contenido' => 'Revisa esta imagen',
            'imagenes' => [$imagen],
        ])
        ->assertRedirect();

    $mensajes = $conversacion->mensajes()->oldest()->get();
    expect($mensajes)->toHaveCount(2);

    $mensajeUsuario = $mensajes[0];
    expect($mensajeUsuario->rol)->toBe('usuario')
        ->and($mensajeUsuario->imagenes()->count())->toBe(1);

    $imagenGuardada = $mensajeUsuario->imagenes()->first();
    expect($imagenGuardada)->not->toBeNull()
        ->and($imagenGuardada->nombre_original)->toBe('planta.jpg')
        ->and($imagenGuardada->tipo_mime)->toContain('image');

    Storage::disk('private')->assertExists($imagenGuardada->ruta_almacenamiento);

    $resultado = $mensajeUsuario->resultadoAnalisis;
    expect($resultado)->not->toBeNull()
        ->and($resultado->cultivo_detectado)->toBe('Sandia')
        ->and($resultado->problema_detectado)->toBe('Tizón tardío')
        ->and($resultado->nivel_confianza)->toBe(78)
        ->and($resultado->nivel_gravedad)->toBe('medio')
        ->and($resultado->requiere_asesor_humano)->toBeFalse();

    $mensajeAsistente = $mensajes[1];
    expect($mensajeAsistente->rol)->toBe('asistente')
        ->and($mensajeAsistente->contenido)->toContain('tizón tardío');
});

test('imagen con tipo no permitido es rechazada por validacion', function () {
    Storage::fake('private');

    $user = User::factory()->create();
    $conversacion = Conversacion::factory()->create(['user_id' => $user->id]);
    $token = 'test-token';
    $archivo = UploadedFile::fake()->create('documento.pdf', 100, 'application/pdf');

    $this->withSession(['_token' => $token])
        ->actingAs($user)
        ->post("/conversaciones/{$conversacion->id}/mensajes", [
            '_token' => $token,
            'contenido' => 'Mira esto',
            'imagenes' => [$archivo],
        ])
        ->assertSessionHasErrors('imagenes.0');

    expect($conversacion->mensajes()->count())->toBe(0);
});

test('falla durante flujo con imagen revierte mensaje e imagenes', function () {
    Storage::fake('private');
    $this->withoutExceptionHandling();

    $servicioMock = Mockery::mock(ServicioIA::class);
    $servicioMock->shouldReceive('analizarImagenes')->once()->andThrow(new RuntimeException('Fallo de análisis'));
    $this->app->instance(ServicioIA::class, $servicioMock);

    $user = User::factory()->create();
    $conversacion = Conversacion::factory()->create(['user_id' => $user->id]);
    $token = 'test-token';
    $imagen = UploadedFile::fake()->image('planta.jpg', 200, 200);
    $rutaEsperada = $imagen->hashName('imagenes_chat');
    $exceptionWasThrown = false;

    try {
        $this->withSession(['_token' => $token])
            ->actingAs($user)
            ->post("/conversaciones/{$conversacion->id}/mensajes", [
                '_token' => $token,
                'contenido' => 'Revisa esta imagen',
                'imagenes' => [$imagen],
            ]);
    } catch (RuntimeException $exception) {
        $exceptionWasThrown = true;
        expect($exception->getMessage())->toBe('Fallo de análisis');
    }

    expect($exceptionWasThrown)->toBeTrue()
        ->and($conversacion->mensajes()->count())->toBe(0);
    Storage::disk('private')->assertMissing($rutaEsperada);
});

test('se rechazan mas de 5 imagenes por mensaje', function () {
    Storage::fake('private');

    $user = User::factory()->create();
    $conversacion = Conversacion::factory()->create(['user_id' => $user->id]);
    $token = 'test-token';
    $imagenes = array_fill(0, 6, UploadedFile::fake()->image('foto.jpg'));

    $this->withSession(['_token' => $token])
        ->actingAs($user)
        ->post("/conversaciones/{$conversacion->id}/mensajes", [
            '_token' => $token,
            'contenido' => 'Muchas fotos',
            'imagenes' => $imagenes,
        ])
        ->assertSessionHasErrors('imagenes');
});

test('mensaje solo con texto no llama a analizarImagenes', function () {
    $servicioMock = Mockery::mock(ServicioIA::class);
    $servicioMock->shouldReceive('generarRespuesta')->once()->andReturn('Respuesta de texto plano.');
    $servicioMock->shouldNotReceive('analizarImagenes');
    $this->app->instance(ServicioIA::class, $servicioMock);

    $user = User::factory()->create();
    $conversacion = Conversacion::factory()->create(['user_id' => $user->id]);
    $token = 'test-token';

    $this->withSession(['_token' => $token])
        ->actingAs($user)
        ->post("/conversaciones/{$conversacion->id}/mensajes", [
            '_token' => $token,
            'contenido' => 'Tengo plagas en maiz',
        ])
        ->assertRedirect();

    expect($conversacion->mensajes()->count())->toBe(2);
});

test('acceder a imagen de otra persona devuelve 403', function () {
    Storage::fake('private');

    $propietario = User::factory()->create();
    $intruso = User::factory()->create();
    $conversacion = Conversacion::factory()->create(['user_id' => $propietario->id]);

    $mensaje = $conversacion->mensajes()->create([
        'user_id' => $propietario->id,
        'rol' => 'usuario',
        'contenido' => 'test',
    ]);

    $imagenArchivo = UploadedFile::fake()->image('foto.jpg');
    $ruta = $imagenArchivo->store('imagenes_chat', 'private');

    $imagenMensaje = $mensaje->imagenes()->create([
        'ruta_almacenamiento' => $ruta,
        'nombre_original' => 'foto.jpg',
        'tipo_mime' => 'image/jpeg',
        'tamano_bytes' => 1024,
    ]);

    $this->actingAs($intruso)
        ->get("/imagenes/{$imagenMensaje->id}")
        ->assertForbidden();
});
