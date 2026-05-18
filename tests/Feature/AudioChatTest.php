<?php

use App\Contracts\ServicioIA;
use App\Jobs\ProcesarAudioMensajeConIA;
use App\Jobs\ProcesarImagenAudioMensajeConIA;
use App\Models\Conversacion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

test('audio solo guarda mensajes procesando y despacha job de ia', function () {
    Storage::fake('private');
    Queue::fake();

    $servicioMock = Mockery::mock(ServicioIA::class);
    $servicioMock->shouldNotReceive('transcribirAudio');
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

    expect($mensajes)->toHaveCount(2)
        ->and($mensajes[0]->rol)->toBe('usuario')
        ->and($mensajes[0]->contenido)->toBe('Audio adjunto.')
        ->and($mensajes[0]->estado_ia)->toBe('procesando')
        ->and($mensajes[1]->rol)->toBe('asistente')
        ->and($mensajes[1]->contenido)->toContain('Estoy transcribiendo tu audio')
        ->and($mensajes[1]->estado_ia)->toBe('procesando');

    $audioGuardado = $mensajes[0]->audios()->first();

    expect($audioGuardado)->not->toBeNull()
        ->and($audioGuardado->nombre_original)->toBe('consulta.webm')
        ->and($audioGuardado->tipo_mime)->toContain('audio');

    Storage::disk('private')->assertExists($audioGuardado->ruta_almacenamiento);

    Queue::assertPushed(ProcesarAudioMensajeConIA::class, function (ProcesarAudioMensajeConIA $job) use ($mensajes, $audioGuardado): bool {
        return $job->mensajeUsuarioId === $mensajes[0]->id
            && $job->audioMensajeId === $audioGuardado->id
            && $job->mensajeAsistenteId === $mensajes[1]->id;
    });
});

test('job de audio genera transcripcion y respuesta textual', function () {
    Storage::fake('private');

    $user = User::factory()->create();
    $conversacion = Conversacion::factory()->create(['user_id' => $user->id]);
    $mensajeUsuario = $conversacion->mensajes()->create([
        'user_id' => $user->id,
        'rol' => 'usuario',
        'contenido' => 'Audio adjunto.',
        'estado_ia' => 'procesando',
    ]);
    $mensajeAsistente = $conversacion->mensajes()->create([
        'user_id' => null,
        'rol' => 'asistente',
        'contenido' => 'Estoy transcribiendo tu audio. En un momento tendré la respuesta.',
        'estado_ia' => 'procesando',
    ]);
    $ruta = 'audios_chat/consulta.webm';
    Storage::disk('private')->put($ruta, 'fake-audio-bytes');
    $audioGuardado = $mensajeUsuario->audios()->create([
        'ruta_almacenamiento' => $ruta,
        'nombre_original' => 'consulta.webm',
        'tipo_mime' => 'audio/webm',
        'tamano_bytes' => 1024,
        'duracion_segundos' => null,
    ]);

    $servicioMock = Mockery::mock(ServicioIA::class);
    $servicioMock->shouldReceive('transcribirAudio')
        ->once()
        ->with(Mockery::on(fn (string $audioBase64): bool => base64_decode($audioBase64, true) === 'fake-audio-bytes'), 'audio/webm', Mockery::type(Conversacion::class))
        ->andReturn([
            'transcripcion' => 'Mi maiz tiene manchas en las hojas',
            'error' => null,
        ]);
    $servicioMock->shouldReceive('generarRespuesta')
        ->once()
        ->with('Mi maiz tiene manchas en las hojas', Mockery::type(Conversacion::class))
        ->andReturn('Probablemente es un problema foliar. Revisa el enves de las hojas.');
    $servicioMock->shouldNotReceive('analizarImagenes');

    (new ProcesarAudioMensajeConIA($mensajeUsuario->id, $audioGuardado->id, $mensajeAsistente->id))->handle($servicioMock);

    $mensajes = $conversacion->mensajes()->oldest()->get();

    expect($mensajes)->toHaveCount(2)
        ->and($mensajes[0]->rol)->toBe('usuario')
        ->and($mensajes[0]->contenido)->toBe('Audio adjunto.')
        ->and($mensajes[0]->audios()->first()->transcripcion)->toBe('Mi maiz tiene manchas en las hojas')
        ->and($mensajes[0]->estado_ia)->toBe('completado')
        ->and($mensajes[1]->rol)->toBe('asistente')
        ->and($mensajes[1]->contenido)->toContain('problema foliar')
        ->and($mensajes[1]->estado_ia)->toBe('completado');
});

test('audio-only usa la transcripcion como consulta principal para generar respuesta', function () {
    Storage::fake('private');

    $user = User::factory()->create();
    $conversacion = Conversacion::factory()->create(['user_id' => $user->id]);
    $mensajeUsuario = $conversacion->mensajes()->create([
        'user_id' => $user->id,
        'rol' => 'usuario',
        'contenido' => 'Audio adjunto.',
        'estado_ia' => 'procesando',
    ]);
    $mensajeAsistente = $conversacion->mensajes()->create([
        'user_id' => null,
        'rol' => 'asistente',
        'contenido' => 'Estoy transcribiendo tu audio. En un momento tendré la respuesta.',
        'estado_ia' => 'procesando',
    ]);
    $ruta = 'audios_chat/consulta-cafe.webm';
    Storage::disk('private')->put($ruta, 'fake-audio-bytes');
    $audioGuardado = $mensajeUsuario->audios()->create([
        'ruta_almacenamiento' => $ruta,
        'nombre_original' => 'consulta-cafe.webm',
        'tipo_mime' => 'audio/webm',
        'tamano_bytes' => 1024,
        'duracion_segundos' => null,
    ]);

    $servicioMock = Mockery::mock(ServicioIA::class);
    $servicioMock->shouldReceive('transcribirAudio')
        ->once()
        ->andReturn([
            'transcripcion' => 'Mi café tiene unas manchas amarillas.',
            'error' => null,
        ]);
    $servicioMock->shouldReceive('generarRespuesta')
        ->once()
        ->with('Mi café tiene unas manchas amarillas.', Mockery::type(Conversacion::class))
        ->andReturn('Revisa el envés de las hojas y confirma si hay polvillo amarillo.');
    $servicioMock->shouldNotReceive('analizarImagenes');

    (new ProcesarAudioMensajeConIA($mensajeUsuario->id, $audioGuardado->id, $mensajeAsistente->id))->handle($servicioMock);

    $mensajes = $conversacion->mensajes()->oldest()->get();

    expect($mensajes[0]->contenido)->toBe('Audio adjunto.')
        ->and($mensajes[0]->audios()->first()->transcripcion)->toBe('Mi café tiene unas manchas amarillas.')
        ->and($mensajes[1]->contenido)->toContain('Revisa el envés');
});

test('job de audio conserva transcripcion cuando falla generacion de respuesta', function () {
    Storage::fake('private');

    $user = User::factory()->create();
    $conversacion = Conversacion::factory()->create(['user_id' => $user->id]);
    $mensajeUsuario = $conversacion->mensajes()->create([
        'user_id' => $user->id,
        'rol' => 'usuario',
        'contenido' => 'Audio adjunto.',
        'estado_ia' => 'procesando',
    ]);
    $mensajeAsistente = $conversacion->mensajes()->create([
        'user_id' => null,
        'rol' => 'asistente',
        'contenido' => 'Estoy transcribiendo tu audio. En un momento tendré la respuesta.',
        'estado_ia' => 'procesando',
    ]);
    $ruta = 'audios_chat/consulta.webm';
    Storage::disk('private')->put($ruta, 'fake-audio-bytes');
    $audioGuardado = $mensajeUsuario->audios()->create([
        'ruta_almacenamiento' => $ruta,
        'nombre_original' => 'consulta.webm',
        'tipo_mime' => 'audio/webm',
        'tamano_bytes' => 1024,
        'duracion_segundos' => null,
    ]);

    $servicioMock = Mockery::mock(ServicioIA::class);
    $servicioMock->shouldReceive('transcribirAudio')
        ->once()
        ->andReturn([
            'transcripcion' => 'Mi maiz tiene gusanos en las hojas',
            'error' => null,
        ]);
    $servicioMock->shouldReceive('generarRespuesta')
        ->once()
        ->with('Mi maiz tiene gusanos en las hojas', Mockery::type(Conversacion::class))
        ->andThrow(new ConnectionException('cURL error 28: Operation timed out'));
    $servicioMock->shouldNotReceive('analizarImagenes');

    (new ProcesarAudioMensajeConIA($mensajeUsuario->id, $audioGuardado->id, $mensajeAsistente->id))->handle($servicioMock);

    $mensajes = $conversacion->mensajes()->oldest()->get();

    expect($mensajes)->toHaveCount(2)
        ->and($mensajes[0]->contenido)->toBe('Audio adjunto.')
        ->and($mensajes[0]->audios()->first()->transcripcion)->toBe('Mi maiz tiene gusanos en las hojas')
        ->and($mensajes[0]->estado_ia)->toBe('completado')
        ->and($mensajes[1]->contenido)->toContain('servicio de IA')
        ->and($mensajes[1]->contenido)->toContain('Intenta de nuevo en breve')
        ->and($mensajes[1]->error_ia)->toBe($mensajes[1]->contenido)
        ->and($mensajes[1]->estado_ia)->toBe('error');
});

test('job de audio marca error en asistente cuando generar respuesta devuelve mensaje de timeout', function () {
    Storage::fake('private');

    $user = User::factory()->create();
    $conversacion = Conversacion::factory()->create(['user_id' => $user->id]);
    $mensajeUsuario = $conversacion->mensajes()->create([
        'user_id' => $user->id,
        'rol' => 'usuario',
        'contenido' => 'Audio adjunto.',
        'estado_ia' => 'procesando',
    ]);
    $mensajeAsistente = $conversacion->mensajes()->create([
        'user_id' => null,
        'rol' => 'asistente',
        'contenido' => 'Estoy transcribiendo tu audio. En un momento tendrÃ© la respuesta.',
        'estado_ia' => 'procesando',
    ]);
    $ruta = 'audios_chat/consulta-timeout.webm';
    Storage::disk('private')->put($ruta, 'fake-audio-bytes');
    $audioGuardado = $mensajeUsuario->audios()->create([
        'ruta_almacenamiento' => $ruta,
        'nombre_original' => 'consulta-timeout.webm',
        'tipo_mime' => 'audio/webm',
        'tamano_bytes' => 1024,
        'duracion_segundos' => null,
    ]);

    $mensajeErrorGeneracion = 'El servicio de IA no respondiÃ³ a tiempo o estÃ¡ temporalmente inestable. Intenta de nuevo en breve.';

    $servicioMock = Mockery::mock(ServicioIA::class);
    $servicioMock->shouldReceive('transcribirAudio')
        ->once()
        ->andReturn([
            'transcripcion' => 'Mi cafÃ© tiene unas manchas amarillas.',
            'error' => null,
        ]);
    $servicioMock->shouldReceive('generarRespuesta')
        ->once()
        ->with('Mi cafÃ© tiene unas manchas amarillas.', Mockery::type(Conversacion::class))
        ->andReturn($mensajeErrorGeneracion);
    $servicioMock->shouldNotReceive('analizarImagenes');

    (new ProcesarAudioMensajeConIA($mensajeUsuario->id, $audioGuardado->id, $mensajeAsistente->id))->handle($servicioMock);

    $mensajes = $conversacion->mensajes()->oldest()->get();

    expect($mensajes)->toHaveCount(2)
        ->and($mensajes[0]->estado_ia)->toBe('completado')
        ->and($mensajes[0]->error_ia)->toBeNull()
        ->and($mensajes[0]->audios()->first()->transcripcion)->toBe('Mi cafÃ© tiene unas manchas amarillas.')
        ->and($mensajes[1]->estado_ia)->toBe('error')
        ->and($mensajes[1]->error_ia)->toBe($mensajeErrorGeneracion)
        ->and($mensajes[1]->contenido)->toBe($mensajeErrorGeneracion);
});

test('audio grabado con mime type que incluye codecs es aceptado', function () {
    Storage::fake('private');
    Queue::fake();

    $servicioMock = Mockery::mock(ServicioIA::class);
    $servicioMock->shouldNotReceive('transcribirAudio');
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
        ->and($mensajeUsuario->contenido)->toBe('Audio adjunto.')
        ->and($mensajeUsuario->estado_ia)->toBe('procesando')
        ->and($mensajeUsuario->audios()->count())->toBe(1)
        ->and($conversacion->mensajes()->count())->toBe(2);

    Queue::assertPushed(ProcesarAudioMensajeConIA::class);
});

test('job envia audio guardado como video webm a gemini como audio webm', function () {
    Storage::fake('private');

    $user = User::factory()->create();
    $conversacion = Conversacion::factory()->create(['user_id' => $user->id]);
    $mensajeUsuario = $conversacion->mensajes()->create([
        'user_id' => $user->id,
        'rol' => 'usuario',
        'contenido' => 'Audio adjunto.',
        'estado_ia' => 'procesando',
    ]);
    $mensajeAsistente = $conversacion->mensajes()->create([
        'user_id' => null,
        'rol' => 'asistente',
        'contenido' => 'Estoy transcribiendo tu audio. En un momento tendré la respuesta.',
        'estado_ia' => 'procesando',
    ]);
    $ruta = 'audios_chat/consulta.webm';
    Storage::disk('private')->put($ruta, 'fake-audio-bytes');
    $audioGuardado = $mensajeUsuario->audios()->create([
        'ruta_almacenamiento' => $ruta,
        'nombre_original' => 'consulta.webm',
        'tipo_mime' => 'video/webm',
        'tamano_bytes' => 1024,
        'duracion_segundos' => null,
    ]);

    $servicioMock = Mockery::mock(ServicioIA::class);
    $servicioMock->shouldReceive('transcribirAudio')
        ->once()
        ->with(
            Mockery::on(fn (string $audioBase64): bool => base64_decode($audioBase64, true) === 'fake-audio-bytes'),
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

    (new ProcesarAudioMensajeConIA($mensajeUsuario->id, $audioGuardado->id, $mensajeAsistente->id))->handle($servicioMock);

    expect($audioGuardado->tipo_mime)->toBe('video/webm')
        ->and($mensajeAsistente->refresh()->contenido)->toBe('Respuesta basada en audio webm.');
});

test('audio guardado como video webm conserva mime original y despacha job', function () {
    Storage::fake('private');
    Queue::fake();

    $servicioMock = Mockery::mock(ServicioIA::class);
    $servicioMock->shouldNotReceive('transcribirAudio');
    $servicioMock->shouldNotReceive('generarRespuesta');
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

    Queue::assertPushed(ProcesarAudioMensajeConIA::class);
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

test('audio con imagen sin texto guarda adjuntos y despacha job de analisis', function () {
    Storage::fake('private');
    Queue::fake();

    $servicioMock = Mockery::mock(ServicioIA::class);
    $servicioMock->shouldNotReceive('analizarImagenes');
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
        ->and($mensajeUsuario->contenido)->toBe('Imagen y audio adjuntos.')
        ->and($mensajeUsuario->estado_ia)->toBe('procesando')
        ->and($mensajeUsuario->audios()->count())->toBe(1)
        ->and($mensajeUsuario->imagenes()->count())->toBe(1)
        ->and($mensajeUsuario->resultadoAnalisis)->toBeNull()
        ->and($mensajes[1]->contenido)->toBe('Analizando imagen y audio...')
        ->and($mensajes[1]->estado_ia)->toBe('procesando');

    Queue::assertPushed(ProcesarImagenAudioMensajeConIA::class, function (ProcesarImagenAudioMensajeConIA $job) use ($mensajes): bool {
        return $job->mensajeUsuarioId === $mensajes[0]->id
            && $job->mensajeAsistenteId === $mensajes[1]->id;
    });
});

test('audio con imagen y solo contexto guiado se procesa en cola para transcribir audio', function () {
    Storage::fake('private');
    Queue::fake();

    $servicioMock = Mockery::mock(ServicioIA::class);
    $servicioMock->shouldNotReceive('analizarImagenes');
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
            'contenido' => 'Cultivo seleccionado: cafe. El usuario adjuntÃ³ una imagen para anÃ¡lisis.',
            'audio' => $audio,
            'imagenes' => [$imagen],
        ])
        ->assertRedirect();

    $mensajes = $conversacion->mensajes()->oldest()->get();

    expect($mensajes)->toHaveCount(2)
        ->and($mensajes[0]->contenido)->toContain('Cultivo seleccionado: cafe')
        ->and($mensajes[0]->estado_ia)->toBe('procesando')
        ->and($mensajes[0]->audios()->count())->toBe(1)
        ->and($mensajes[0]->imagenes()->count())->toBe(1)
        ->and($mensajes[1]->estado_ia)->toBe('procesando');

    Queue::assertPushed(ProcesarImagenAudioMensajeConIA::class);
});

test('audio con imagen y texto procesa de forma asincrona y conserva adjuntos', function () {
    Storage::fake('private');
    Queue::fake();

    $servicioMock = Mockery::mock(ServicioIA::class);
    $servicioMock->shouldNotReceive('analizarImagenes');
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
            'contenido' => 'El maiz tiene manchas',
            'audio' => $audio,
            'imagenes' => [$imagen],
        ])
        ->assertRedirect();

    $mensajes = $conversacion->mensajes()->oldest()->get();
    $mensajeUsuario = $mensajes[0];

    expect($mensajes)->toHaveCount(2)
        ->and($mensajeUsuario->contenido)->toBe('El maiz tiene manchas')
        ->and($mensajeUsuario->estado_ia)->toBe('procesando')
        ->and($mensajeUsuario->audios()->count())->toBe(1)
        ->and($mensajeUsuario->imagenes()->count())->toBe(1)
        ->and($mensajeUsuario->resultadoAnalisis)->toBeNull()
        ->and($mensajes[1]->estado_ia)->toBe('procesando');

    Queue::assertPushed(ProcesarImagenAudioMensajeConIA::class);
});

test('job de imagen con audio usa transcripcion como contexto del analisis visual', function () {
    Storage::fake('private');

    $user = User::factory()->create();
    $conversacion = Conversacion::factory()->create(['user_id' => $user->id]);
    $mensajeUsuario = $conversacion->mensajes()->create([
        'user_id' => $user->id,
        'rol' => 'usuario',
        'contenido' => 'Cultivo seleccionado: maiz. El usuario adjuntÃ³ una imagen para anÃ¡lisis.',
        'estado_ia' => 'procesando',
    ]);
    $mensajeAsistente = $conversacion->mensajes()->create([
        'user_id' => null,
        'rol' => 'asistente',
        'contenido' => 'Analizando imagen y audio...',
        'estado_ia' => 'procesando',
    ]);
    Storage::disk('private')->put('audios_chat/contexto.webm', 'fake-audio-bytes');
    Storage::disk('private')->put('imagenes_chat/planta.jpg', 'fake-image-bytes');
    $audioGuardado = $mensajeUsuario->audios()->create([
        'ruta_almacenamiento' => 'audios_chat/contexto.webm',
        'nombre_original' => 'contexto.webm',
        'tipo_mime' => 'audio/webm',
        'tamano_bytes' => 1024,
        'duracion_segundos' => null,
    ]);
    $mensajeUsuario->imagenes()->create([
        'ruta_almacenamiento' => 'imagenes_chat/planta.jpg',
        'nombre_original' => 'planta.jpg',
        'tipo_mime' => 'image/jpeg',
        'tamano_bytes' => 2048,
    ]);

    $servicioMock = Mockery::mock(ServicioIA::class);
    $servicioMock->shouldReceive('transcribirAudio')
        ->once()
        ->with(Mockery::on(fn (string $audioBase64): bool => base64_decode($audioBase64, true) === 'fake-audio-bytes'), 'audio/webm', Mockery::type(Conversacion::class))
        ->andReturn([
            'transcripcion' => 'Mi maiz tiene manchas amarillas',
            'error' => null,
        ]);
    $servicioMock->shouldReceive('analizarImagenes')
        ->once()
        ->with(
            Mockery::on(fn (string $contexto): bool => str_contains($contexto, 'Cultivo seleccionado: maiz')
                && str_contains($contexto, 'Transcripcion del audio: Mi maiz tiene manchas amarillas')),
            Mockery::type(Conversacion::class),
            Mockery::on(fn (array $imagenes): bool => count($imagenes) === 1
                && $imagenes[0]['mime_type'] === 'image/jpeg'
                && base64_decode($imagenes[0]['data'], true) === 'fake-image-bytes')
        )
        ->andReturn([
            'cultivo_detectado' => 'maiz',
            'problema_detectado' => 'Mancha foliar',
            'nivel_confianza' => 80,
            'nivel_gravedad' => 'medio',
            'accion_sugerida' => 'Revisar avance del dano.',
            'requiere_asesor_humano' => false,
            'respuesta_texto' => 'Se observa posible mancha foliar en maiz.',
        ]);
    $servicioMock->shouldNotReceive('generarRespuesta');

    (new ProcesarImagenAudioMensajeConIA($mensajeUsuario->id, $audioGuardado->id, $mensajeAsistente->id))->handle($servicioMock);

    $mensajes = $conversacion->mensajes()->oldest()->get();

    expect($mensajes[0]->contenido)->toBe('Cultivo seleccionado: maiz. El usuario adjuntÃ³ una imagen para anÃ¡lisis.')
        ->and($mensajes[0]->audios()->first()->transcripcion)->toBe('Mi maiz tiene manchas amarillas')
        ->and($mensajes[0]->estado_ia)->toBe('completado')
        ->and($mensajes[0]->resultadoAnalisis)->not->toBeNull()
        ->and($mensajes[0]->resultadoAnalisis->problema_detectado)->toBe('Mancha foliar')
        ->and($mensajes[1]->contenido)->toBe('Se observa posible mancha foliar en maiz.')
        ->and($mensajes[1]->estado_ia)->toBe('completado');
});

test('job de imagen con audio queda en error si falla transcripcion y no analiza imagen', function () {
    Storage::fake('private');

    $user = User::factory()->create();
    $conversacion = Conversacion::factory()->create(['user_id' => $user->id]);
    $mensajeUsuario = $conversacion->mensajes()->create([
        'user_id' => $user->id,
        'rol' => 'usuario',
        'contenido' => 'Imagen y audio adjuntos.',
        'estado_ia' => 'procesando',
    ]);
    $mensajeAsistente = $conversacion->mensajes()->create([
        'user_id' => null,
        'rol' => 'asistente',
        'contenido' => 'Analizando imagen y audio...',
        'estado_ia' => 'procesando',
    ]);
    Storage::disk('private')->put('audios_chat/contexto.webm', 'fake-audio-bytes');
    Storage::disk('private')->put('imagenes_chat/planta.jpg', 'fake-image-bytes');
    $audioGuardado = $mensajeUsuario->audios()->create([
        'ruta_almacenamiento' => 'audios_chat/contexto.webm',
        'nombre_original' => 'contexto.webm',
        'tipo_mime' => 'audio/webm',
        'tamano_bytes' => 1024,
        'duracion_segundos' => null,
    ]);
    $mensajeUsuario->imagenes()->create([
        'ruta_almacenamiento' => 'imagenes_chat/planta.jpg',
        'nombre_original' => 'planta.jpg',
        'tipo_mime' => 'image/jpeg',
        'tamano_bytes' => 2048,
    ]);

    $servicioMock = Mockery::mock(ServicioIA::class);
    $servicioMock->shouldReceive('transcribirAudio')
        ->once()
        ->andReturn([
            'transcripcion' => null,
            'error' => 'No pude transcribir el audio en este momento. Intenta de nuevo en breve.',
        ]);
    $servicioMock->shouldNotReceive('analizarImagenes');
    $servicioMock->shouldNotReceive('generarRespuesta');

    (new ProcesarImagenAudioMensajeConIA($mensajeUsuario->id, $audioGuardado->id, $mensajeAsistente->id))->handle($servicioMock);

    $mensajes = $conversacion->mensajes()->oldest()->get();

    expect($mensajes[0]->contenido)->toBe('Imagen y audio adjuntos.')
        ->and($mensajes[0]->estado_ia)->toBe('error')
        ->and($mensajes[0]->error_ia)->toContain('No pude transcribir el audio en este momento')
        ->and($mensajes[0]->resultadoAnalisis)->toBeNull()
        ->and($mensajes[1]->contenido)->toContain('No pude transcribir el audio')
        ->and($mensajes[1]->estado_ia)->toBe('error');
});

test('job de imagen con audio conserva transcripcion si falla analisis visual', function () {
    Storage::fake('private');

    $user = User::factory()->create();
    $conversacion = Conversacion::factory()->create(['user_id' => $user->id]);
    $mensajeUsuario = $conversacion->mensajes()->create([
        'user_id' => $user->id,
        'rol' => 'usuario',
        'contenido' => 'Imagen y audio adjuntos.',
        'estado_ia' => 'procesando',
    ]);
    $mensajeAsistente = $conversacion->mensajes()->create([
        'user_id' => null,
        'rol' => 'asistente',
        'contenido' => 'Analizando imagen y audio...',
        'estado_ia' => 'procesando',
    ]);
    Storage::disk('private')->put('audios_chat/contexto.webm', 'fake-audio-bytes');
    Storage::disk('private')->put('imagenes_chat/planta.jpg', 'fake-image-bytes');
    $audioGuardado = $mensajeUsuario->audios()->create([
        'ruta_almacenamiento' => 'audios_chat/contexto.webm',
        'nombre_original' => 'contexto.webm',
        'tipo_mime' => 'audio/webm',
        'tamano_bytes' => 1024,
        'duracion_segundos' => null,
    ]);
    $mensajeUsuario->imagenes()->create([
        'ruta_almacenamiento' => 'imagenes_chat/planta.jpg',
        'nombre_original' => 'planta.jpg',
        'tipo_mime' => 'image/jpeg',
        'tamano_bytes' => 2048,
    ]);

    $servicioMock = Mockery::mock(ServicioIA::class);
    $servicioMock->shouldReceive('transcribirAudio')
        ->once()
        ->andReturn([
            'transcripcion' => 'Mi cafe tiene manchas',
            'error' => null,
        ]);
    $servicioMock->shouldReceive('analizarImagenes')
        ->once()
        ->with('Transcripcion del audio: Mi cafe tiene manchas', Mockery::type(Conversacion::class), Mockery::type('array'))
        ->andThrow(new RuntimeException('Fallo de analisis'));
    $servicioMock->shouldNotReceive('generarRespuesta');

    (new ProcesarImagenAudioMensajeConIA($mensajeUsuario->id, $audioGuardado->id, $mensajeAsistente->id))->handle($servicioMock);

    $mensajes = $conversacion->mensajes()->oldest()->get();

    expect($mensajes[0]->contenido)->toBe('Imagen y audio adjuntos.')
        ->and($mensajes[0]->audios()->first()->transcripcion)->toBe('Mi cafe tiene manchas')
        ->and($mensajes[0]->estado_ia)->toBe('error')
        ->and($mensajes[1]->contenido)->toContain('no pude completar el an')
        ->and($mensajes[1]->estado_ia)->toBe('error');
});

test('error de transcripcion no rompe guardado de audio ni flujo de chat', function () {
    Storage::fake('private');

    $user = User::factory()->create();
    $conversacion = Conversacion::factory()->create(['user_id' => $user->id]);
    $mensajeUsuario = $conversacion->mensajes()->create([
        'user_id' => $user->id,
        'rol' => 'usuario',
        'contenido' => 'Audio adjunto.',
        'estado_ia' => 'procesando',
    ]);
    $mensajeAsistente = $conversacion->mensajes()->create([
        'user_id' => null,
        'rol' => 'asistente',
        'contenido' => 'Estoy transcribiendo tu audio. En un momento tendré la respuesta.',
        'estado_ia' => 'procesando',
    ]);
    $ruta = 'audios_chat/consulta.webm';
    Storage::disk('private')->put($ruta, 'fake-audio-bytes');
    $audioGuardado = $mensajeUsuario->audios()->create([
        'ruta_almacenamiento' => $ruta,
        'nombre_original' => 'consulta.webm',
        'tipo_mime' => 'audio/webm',
        'tamano_bytes' => 1024,
        'duracion_segundos' => null,
    ]);

    $servicioMock = Mockery::mock(ServicioIA::class);
    $servicioMock->shouldReceive('transcribirAudio')
        ->once()
        ->andReturn([
            'transcripcion' => null,
            'error' => 'No pude transcribir el audio porque Gemini devolvió un error. Intenta de nuevo en breve.',
        ]);
    $servicioMock->shouldNotReceive('generarRespuesta');
    $servicioMock->shouldNotReceive('analizarImagenes');

    (new ProcesarAudioMensajeConIA($mensajeUsuario->id, $audioGuardado->id, $mensajeAsistente->id))->handle($servicioMock);

    $mensajes = $conversacion->mensajes()->oldest()->get();

    expect($mensajes)->toHaveCount(2)
        ->and($mensajes[0]->contenido)->toBe('Audio adjunto.')
        ->and($mensajes[0]->estado_ia)->toBe('error')
        ->and($mensajes[1]->rol)->toBe('asistente')
        ->and($mensajes[1]->contenido)->toContain('No pude transcribir el audio')
        ->and($mensajes[1]->estado_ia)->toBe('error')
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

test('transcripcion de audio no se serializa al frontend del chat', function () {
    Storage::fake('private');

    $user = User::factory()->create();
    $conversacion = Conversacion::factory()->create(['user_id' => $user->id]);
    $mensaje = $conversacion->mensajes()->create([
        'user_id' => $user->id,
        'rol' => 'usuario',
        'contenido' => 'Audio adjunto.',
    ]);

    $ruta = 'audios_chat/privado.webm';
    Storage::disk('private')->put($ruta, 'fake-audio-bytes');

    $mensaje->audios()->create([
        'ruta_almacenamiento' => $ruta,
        'nombre_original' => 'privado.webm',
        'tipo_mime' => 'audio/webm',
        'tamano_bytes' => 1024,
        'duracion_segundos' => null,
        'transcripcion' => 'Texto interno no visible',
    ]);

    $this->actingAs($user)
        ->get("/conversaciones/{$conversacion->id}")
        ->assertInertia(fn ($page) => $page
            ->where('conversacion.mensajes.0.contenido', 'Audio adjunto.')
            ->missing('conversacion.mensajes.0.audios.0.transcripcion')
        );
});

test('usuario puede generar tts bajo demanda para mensaje del asistente', function () {
    Storage::fake('private');

    $servicioMock = Mockery::mock(ServicioIA::class);
    $servicioMock->shouldReceive('sintetizarAudioRespuesta')
        ->once()
        ->with('Respuesta del asistente para escuchar', Mockery::type(Conversacion::class))
        ->andReturn([
            'audio_wav' => 'fake-wav-binary',
            'mime_type' => 'audio/wav',
            'extension' => 'wav',
            'error' => null,
        ]);
    $servicioMock->shouldNotReceive('generarRespuesta');
    $servicioMock->shouldNotReceive('transcribirAudio');
    $servicioMock->shouldNotReceive('analizarImagenes');
    $this->app->instance(ServicioIA::class, $servicioMock);

    $user = User::factory()->create();
    $conversacion = Conversacion::factory()->create(['user_id' => $user->id]);
    $mensajeAsistente = $conversacion->mensajes()->create([
        'user_id' => null,
        'rol' => 'asistente',
        'contenido' => 'Respuesta del asistente para escuchar',
        'estado_ia' => 'completado',
    ]);

    $this->actingAs($user)
        ->postJson("/mensajes/{$mensajeAsistente->id}/tts")
        ->assertSuccessful()
        ->assertJsonPath('ok', true)
        ->assertJsonStructure([
            'ok',
            'audio' => ['id', 'nombre_original', 'tipo_mime'],
        ]);

    $audioCreado = $mensajeAsistente->refresh()->audios()->first();

    expect($audioCreado)->not->toBeNull()
        ->and($audioCreado->tipo_mime)->toBe('audio/wav')
        ->and($audioCreado->nombre_original)->toContain('respuesta-asistente-');

    Storage::disk('private')->assertExists($audioCreado->ruta_almacenamiento);
});

test('tts bajo demanda reutiliza audio existente sin duplicar registros', function () {
    Storage::fake('private');

    $servicioMock = Mockery::mock(ServicioIA::class);
    $servicioMock->shouldNotReceive('sintetizarAudioRespuesta');
    $servicioMock->shouldNotReceive('generarRespuesta');
    $servicioMock->shouldNotReceive('transcribirAudio');
    $servicioMock->shouldNotReceive('analizarImagenes');
    $this->app->instance(ServicioIA::class, $servicioMock);

    $user = User::factory()->create();
    $conversacion = Conversacion::factory()->create(['user_id' => $user->id]);
    $mensajeAsistente = $conversacion->mensajes()->create([
        'user_id' => null,
        'rol' => 'asistente',
        'contenido' => 'Respuesta lista para audio',
        'estado_ia' => 'completado',
    ]);

    $ruta = 'audios_chat/tts/existente.wav';
    Storage::disk('private')->put($ruta, 'audio-existente');
    $audioExistente = $mensajeAsistente->audios()->create([
        'ruta_almacenamiento' => $ruta,
        'nombre_original' => 'respuesta-asistente-'.$mensajeAsistente->id.'.wav',
        'tipo_mime' => 'audio/wav',
        'tamano_bytes' => 14,
        'duracion_segundos' => null,
    ]);

    $this->actingAs($user)
        ->postJson("/mensajes/{$mensajeAsistente->id}/tts")
        ->assertSuccessful()
        ->assertJsonPath('ok', true)
        ->assertJsonPath('audio.id', $audioExistente->id);

    expect($mensajeAsistente->refresh()->audios()->count())->toBe(1);
});

test('tts bajo demanda devuelve 403 para mensaje de otra persona', function () {
    Storage::fake('private');

    $propietario = User::factory()->create();
    $intruso = User::factory()->create();
    $conversacion = Conversacion::factory()->create(['user_id' => $propietario->id]);
    $mensajeAsistente = $conversacion->mensajes()->create([
        'user_id' => null,
        'rol' => 'asistente',
        'contenido' => 'Respuesta privada',
        'estado_ia' => 'completado',
    ]);

    $this->actingAs($intruso)
        ->postJson("/mensajes/{$mensajeAsistente->id}/tts")
        ->assertForbidden();
});

test('tts bajo demanda falla sin tocar estado ia original del asistente', function () {
    Storage::fake('private');

    $servicioMock = Mockery::mock(ServicioIA::class);
    $servicioMock->shouldReceive('sintetizarAudioRespuesta')
        ->once()
        ->andReturn([
            'audio_wav' => null,
            'mime_type' => null,
            'extension' => null,
            'error' => 'No pude generar el audio de esta respuesta en este momento.',
        ]);
    $servicioMock->shouldNotReceive('generarRespuesta');
    $servicioMock->shouldNotReceive('transcribirAudio');
    $servicioMock->shouldNotReceive('analizarImagenes');
    $this->app->instance(ServicioIA::class, $servicioMock);

    $user = User::factory()->create();
    $conversacion = Conversacion::factory()->create(['user_id' => $user->id]);
    $mensajeAsistente = $conversacion->mensajes()->create([
        'user_id' => null,
        'rol' => 'asistente',
        'contenido' => 'Respuesta con error de audio',
        'estado_ia' => 'completado',
        'error_ia' => null,
        'procesado_ia_en' => now(),
    ]);

    $estadoOriginal = $mensajeAsistente->estado_ia;
    $errorOriginal = $mensajeAsistente->error_ia;
    $procesadoOriginal = optional($mensajeAsistente->procesado_ia_en)?->toDateTimeString();

    $this->actingAs($user)
        ->postJson("/mensajes/{$mensajeAsistente->id}/tts")
        ->assertStatus(502)
        ->assertJsonPath('ok', false)
        ->assertJsonPath('message', 'No pude generar el audio de esta respuesta en este momento.');

    $mensajeAsistente->refresh();

    expect($mensajeAsistente->audios()->count())->toBe(0)
        ->and($mensajeAsistente->estado_ia)->toBe($estadoOriginal)
        ->and($mensajeAsistente->error_ia)->toBe($errorOriginal)
        ->and(optional($mensajeAsistente->procesado_ia_en)?->toDateTimeString())->toBe($procesadoOriginal);
});

test('tts bajo demanda rechaza mensajes que no son del asistente', function () {
    Storage::fake('private');

    $servicioMock = Mockery::mock(ServicioIA::class);
    $servicioMock->shouldNotReceive('sintetizarAudioRespuesta');
    $servicioMock->shouldNotReceive('generarRespuesta');
    $servicioMock->shouldNotReceive('transcribirAudio');
    $servicioMock->shouldNotReceive('analizarImagenes');
    $this->app->instance(ServicioIA::class, $servicioMock);

    $user = User::factory()->create();
    $conversacion = Conversacion::factory()->create(['user_id' => $user->id]);
    $mensajeUsuario = $conversacion->mensajes()->create([
        'user_id' => $user->id,
        'rol' => 'usuario',
        'contenido' => 'Mensaje del usuario',
        'estado_ia' => 'completado',
    ]);

    $this->actingAs($user)
        ->postJson("/mensajes/{$mensajeUsuario->id}/tts")
        ->assertStatus(422)
        ->assertJsonPath('ok', false);

    expect($mensajeUsuario->refresh()->audios()->count())->toBe(0);
});
