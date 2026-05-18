<?php

use App\Contracts\ServicioIA;
use App\Models\Conversacion;
use App\Models\User;
use App\Services\IA\ServicioIAGoogle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

test('servicio ia usa la implementacion de google', function () {
    expect(app(ServicioIA::class))->toBeInstanceOf(ServicioIAGoogle::class);
});

test('servicio ia devuelve mensaje claro cuando falta api key', function () {
    config()->set('ia.gemini.api_key', null);

    $servicio = app(ServicioIAGoogle::class);
    $conversacion = Conversacion::factory()->for(User::factory(), 'usuario')->create();

    $respuesta = $servicio->generarRespuesta('Tengo manchas en hojas de frijol', $conversacion);

    expect($respuesta)->toBe('No pude obtener una respuesta del asistente en este momento. Intenta de nuevo en breve.');
});

test('servicio ia restringe cultivos fuera del catalogo vigente', function () {
    config()->set('ia.gemini.api_key', 'gemini-test-key');
    config()->set('ia.gemini.modelo', 'gemini-test-model');
    config()->set('ia.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta');

    Http::preventStrayRequests();

    $conversacion = Conversacion::factory()->for(User::factory(), 'usuario')->create();

    $respuesta = app(ServicioIAGoogle::class)->generarRespuesta('Tengo plaga en tomate', $conversacion);

    expect($respuesta)->toBe('Por el momento solo puedo ayudarte con café, melón, sandía, maíz y frijol.');
});

test('transcribirAudio envia audio inline a gemini y devuelve texto limpio', function () {
    config()->set('ia.gemini.api_key', 'gemini-test-key');
    config()->set('ia.gemini.modelo', 'gemini-3.1-flash-lite-preview');
    config()->set('ia.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta');

    Http::preventStrayRequests();
    Http::fake([
        'https://generativelanguage.googleapis.com/*' => function (Request $request) {
            expect($request->url())->toContain('/models/gemini-3.1-flash-lite-preview:generateContent');
            expect($request['contents'][0]['role'])->toBe('user');
            expect($request['contents'][0]['parts'][0]['text'])->toContain('Transcribe el audio');
            expect($request['contents'][0]['parts'][1]['inline_data']['mime_type'])->toBe('audio/webm');
            expect($request['contents'][0]['parts'][1]['inline_data']['data'])->toBe(base64_encode('fake-audio-bytes'));

            return Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [
                            ['text' => 'Transcripcion: Tengo plaga en mi maiz'],
                        ],
                    ],
                ]],
            ]);
        },
    ]);

    $conversacion = Conversacion::factory()->for(User::factory(), 'usuario')->create();

    $resultado = app(ServicioIAGoogle::class)->transcribirAudio(base64_encode('fake-audio-bytes'), 'audio/webm', $conversacion);

    expect($resultado['transcripcion'])->toBe('Tengo plaga en mi maiz')
        ->and($resultado['error'])->toBeNull();
});

test('transcribirAudio devuelve error claro cuando gemini no responde a tiempo', function () {
    config()->set('ia.gemini.api_key', 'gemini-test-key');
    config()->set('ia.gemini.modelo', 'gemini-3.1-flash-lite-preview');
    config()->set('ia.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta');

    Log::spy();
    Http::preventStrayRequests();
    Http::fake([
        'https://generativelanguage.googleapis.com/*' => function () {
            throw new ConnectionException('cURL error 28: Operation timed out');
        },
    ]);

    $conversacion = Conversacion::factory()->for(User::factory(), 'usuario')->create();

    $resultado = app(ServicioIAGoogle::class)->transcribirAudio(base64_encode('fake-audio-bytes'), 'audio/webm', $conversacion);

    expect($resultado['transcripcion'])->toBeNull()
        ->and($resultado['error'])->toBe('No pude transcribir el audio porque el servicio de IA no respondió a tiempo. Intenta de nuevo en breve.');

    Log::shouldHaveReceived('warning')
        ->once()
        ->withArgs(function (string $message, array $context) use ($conversacion): bool {
            return $message === 'Gemini connection error'
                && $context['conversation_id'] === $conversacion->id
                && $context['message_preview'] === 'cURL error 28: Operation timed out';
        });
});

test('transcribirAudio devuelve error de configuracion ssl cuando falla certificado', function () {
    config()->set('ia.gemini.api_key', 'gemini-test-key');
    config()->set('ia.gemini.modelo', 'gemini-3.1-flash-lite-preview');
    config()->set('ia.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta');

    Log::spy();
    Http::preventStrayRequests();
    Http::fake([
        'https://generativelanguage.googleapis.com/*' => function () {
            throw new ConnectionException('cURL error 60: SSL certificate OpenSSL verify result: unable to get local issuer certificate');
        },
    ]);

    $conversacion = Conversacion::factory()->for(User::factory(), 'usuario')->create();

    $resultado = app(ServicioIAGoogle::class)->transcribirAudio(base64_encode('fake-audio-bytes'), 'audio/webm', $conversacion);

    expect($resultado['transcripcion'])->toBeNull()
        ->and($resultado['error'])->toBe('No pude transcribir el audio en este momento. Intenta de nuevo en breve.');

    Log::shouldHaveReceived('warning')
        ->once()
        ->withArgs(function (string $message, array $context) use ($conversacion): bool {
            return $message === 'Gemini connection error'
                && $context['conversation_id'] === $conversacion->id
                && str_contains($context['message_preview'], 'cURL error 60');
        });
});

test('transcribirAudio distingue rate limit de proveedor', function () {
    config()->set('ia.gemini.api_key', 'gemini-test-key');
    config()->set('ia.gemini.modelo', 'gemini-test-model');
    config()->set('ia.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta');

    Log::spy();
    Http::preventStrayRequests();
    Http::fake([
        'https://generativelanguage.googleapis.com/*' => Http::response([
            'error' => [
                'message' => 'Quota exceeded. Resource exhausted.',
            ],
        ], 429),
    ]);

    $conversacion = Conversacion::factory()->for(User::factory(), 'usuario')->create();

    $resultado = app(ServicioIAGoogle::class)->transcribirAudio(base64_encode('fake-audio-bytes'), 'audio/webm', $conversacion);

    expect($resultado['transcripcion'])->toBeNull()
        ->and($resultado['error'])->toBe('Gemini alcanzo su limite temporal de consultas. Intenta de nuevo en un momento.');

    Log::shouldHaveReceived('warning')
        ->once()
        ->withArgs(function (string $message, array $context) use ($conversacion): bool {
            return $message === 'Gemini provider error'
                && $context['conversation_id'] === $conversacion->id
                && $context['status_code'] === 429
                && str_contains($context['provider_error'], 'resource exhausted');
        });
});

test('transcribirAudio distingue alta demanda 503 del proveedor', function () {
    config()->set('ia.gemini.api_key', 'gemini-test-key');
    config()->set('ia.gemini.modelo', 'gemini-test-model');
    config()->set('ia.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta');

    Log::spy();
    Http::preventStrayRequests();
    Http::fake([
        'https://generativelanguage.googleapis.com/*' => Http::response([
            'error' => [
                'message' => 'This model is currently experiencing high demand. Please try again later.',
            ],
        ], 503),
    ]);

    $conversacion = Conversacion::factory()->for(User::factory(), 'usuario')->create();

    $resultado = app(ServicioIAGoogle::class)->transcribirAudio(base64_encode('fake-audio-bytes'), 'audio/webm', $conversacion);

    expect($resultado['transcripcion'])->toBeNull()
        ->and($resultado['error'])->toBe('El servicio de IA no respondió a tiempo o está temporalmente inestable. Intenta de nuevo en breve.');

    Log::shouldHaveReceived('warning')
        ->once()
        ->withArgs(function (string $message, array $context) use ($conversacion): bool {
            return $message === 'Gemini provider error'
                && $context['conversation_id'] === $conversacion->id
                && $context['status_code'] === 503
                && str_contains($context['provider_error'], 'high demand');
        });
});

test('servicio ia sanitiza api key en logs de conexion', function () {
    config()->set('ia.gemini.api_key', 'gemini-test-key');
    config()->set('ia.gemini.modelo', 'gemini-test-model');
    config()->set('ia.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta');

    Log::spy();
    Http::preventStrayRequests();

    Http::fake([
        'https://generativelanguage.googleapis.com/*' => function () {
            throw new ConnectionException('cURL error 28 for https://generativelanguage.googleapis.com/v1beta/models/gemini-test-model:generateContent?key=AIzaSyA_REALISTIC_SECRET_1234567890');
        },
    ]);

    $conversacion = Conversacion::factory()->for(User::factory(), 'usuario')->create();
    app(ServicioIAGoogle::class)->generarRespuesta('Consulta sobre maiz', $conversacion);

    Log::shouldHaveReceived('warning')
        ->once()
        ->withArgs(function (string $message, array $context): bool {
            return $message === 'Gemini connection error'
                && str_contains($context['message_preview'], '[REDACTED]')
                && ! str_contains($context['message_preview'], 'AIza');
        });

});

test('servicio ia sanitiza api key en logs de proveedor', function () {
    config()->set('ia.gemini.api_key', 'gemini-test-key');
    config()->set('ia.gemini.modelo', 'gemini-test-model');
    config()->set('ia.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta');

    Log::spy();
    Http::preventStrayRequests();
    Http::fake([
        'https://generativelanguage.googleapis.com/*' => Http::response([
            'error' => [
                'message' => 'Request failed at https://generativelanguage.googleapis.com/v1beta/models/gemini-test-model:generateContent?key=AIzaSyANOTHER_REAL_SECRET_1234567890',
            ],
        ], 400),
    ]);

    $conversacion = Conversacion::factory()->for(User::factory(), 'usuario')->create();
    app(ServicioIAGoogle::class)->transcribirAudio(base64_encode('fake-audio-bytes'), 'audio/webm', $conversacion);

    Log::shouldHaveReceived('warning')
        ->once()
        ->withArgs(function (string $message, array $context): bool {
            $providerError = strtolower((string) ($context['provider_error'] ?? ''));

            return $message === 'Gemini provider error'
                && str_contains($providerError, '[redacted]')
                && ! str_contains($providerError, 'aizasy');
        });
});

test('servicio ia mantiene soporte para cultivos vigentes', function () {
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
                            ['text' => 'Revisa el envés de las hojas de maíz y el avance del daño.'],
                        ],
                    ],
                ],
            ],
        ]),
    ]);

    $conversacion = Conversacion::factory()->for(User::factory(), 'usuario')->create();

    $respuesta = app(ServicioIAGoogle::class)->generarRespuesta('Tengo plaga en maiz', $conversacion);

    expect($respuesta)->toContain('hojas de maíz');
});

test('servicio ia extrae el texto final de gemini', function () {
    config()->set('ia.gemini.api_key', 'gemini-test-key');
    config()->set('ia.gemini.modelo', 'gemini-test-model');
    config()->set('ia.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta');

    Http::preventStrayRequests();
    Http::fake([
        'https://generativelanguage.googleapis.com/*' => function (Request $request) {
            expect($request->url())->toContain('/models/gemini-test-model:generateContent');
            expect($request->url())->toContain('key=gemini-test-key');
            expect($request['system_instruction']['parts'][0]['text'])->toContain('AgroAsistente GT');
            expect($request['system_instruction']['parts'][0]['text'])->toContain('lectura desde movil');
            expect($request['system_instruction']['parts'][0]['text'])->toContain('una sola hipotesis principal');
            expect($request['system_instruction']['parts'][0]['text'])->toContain('accion inmediata');
            expect($request['system_instruction']['parts'][0]['text'])->toContain('No uses markdown visible en la respuesta final');
            expect($request['system_instruction']['parts'][0]['text'])->toContain('2 o 3 preguntas concretas para confirmar');
            expect($request['system_instruction']['parts'][0]['text'])->toContain('preguntas finales diagnosticas, observables y utiles');
            expect($request['contents'][0]['role'])->toBe('user');

            return Http::response([
                'candidates' => [
                    [
                        'content' => [
                            'parts' => [
                                ['text' => 'Monitorea humedad y evita exceso de riego.'],
                                ['text' => 'Si aparecen lesiones nuevas, consulta con un tecnico local.'],
                            ],
                        ],
                    ],
                ],
            ]);
        },
    ]);

    $conversacion = Conversacion::factory()
        ->for(User::factory(), 'usuario')
        ->create();

    $conversacion->mensajes()->create([
        'user_id' => $conversacion->user_id,
        'rol' => 'usuario',
        'contenido' => 'Tengo hongos en melon',
    ]);

    $respuesta = app(ServicioIAGoogle::class)->generarRespuesta('Tengo hongos en melon', $conversacion);

    expect($respuesta)->toBe("Monitorea humedad y evita exceso de riego.\nSi aparecen lesiones nuevas, consulta con un tecnico local.");
});

test('servicio ia limpia markdown crudo y limita bloques largos en la respuesta', function () {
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
                            ['text' => "**Probablemente** es mosca blanca.\n- Revisa el enves hoy.\n- Evita mojar demasiado.\n1. ¿Cuantas hojas tienen puntitos?\n2. ¿Ves insectos pequeños blancos?\n3. ¿El daño sube rapido?\n4. ¿Tambien hay melaza?"],
                        ],
                    ],
                ],
            ],
        ]),
    ]);

    $conversacion = Conversacion::factory()->for(User::factory(), 'usuario')->create();

    $respuesta = app(ServicioIAGoogle::class)->generarRespuesta('Mi frijol tiene puntitos blancos', $conversacion);

    expect($respuesta)->toBe("Probablemente es mosca blanca.\nRevisa el enves hoy.\nEvita mojar demasiado.\n¿Cuantas hojas tienen puntitos?");
});

test('servicio ia instruye respuestas muy breves para mensajes cortos', function () {
    config()->set('ia.gemini.api_key', 'gemini-test-key');
    config()->set('ia.gemini.modelo', 'gemini-test-model');
    config()->set('ia.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta');

    Http::preventStrayRequests();
    Http::fake([
        'https://generativelanguage.googleapis.com/*' => function (Request $request) {
            expect($request['system_instruction']['parts'][0]['text'])->toContain('Si el mensaje es muy corto o amplio');
            expect($request['system_instruction']['parts'][0]['text'])->toContain('responde en 1 o 2 frases cortas');

            return Http::response([
                'candidates' => [
                    [
                        'content' => [
                            'parts' => [
                                ['text' => '¿Necesitas ayuda con plaga, enfermedad o manejo del maiz?'],
                            ],
                        ],
                    ],
                ],
            ]);
        },
    ]);

    $conversacion = Conversacion::factory()->for(User::factory(), 'usuario')->create();

    $respuesta = app(ServicioIAGoogle::class)->generarRespuesta('maiz', $conversacion);

    expect($respuesta)->toBe('¿Necesitas ayuda con plaga, enfermedad o manejo del maiz?');
});

test('servicio ia envia el historial completo de la conversacion', function () {
    config()->set('ia.gemini.api_key', 'gemini-test-key');
    config()->set('ia.gemini.modelo', 'gemini-test-model');
    config()->set('ia.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta');

    Http::preventStrayRequests();
    Http::fake([
        'https://generativelanguage.googleapis.com/*' => function (Request $request) {
            expect($request['contents'])->toHaveCount(3)
                ->and($request['contents'][0]['role'])->toBe('user')
                ->and($request['contents'][0]['parts'][0]['text'])->toBe('Mi maiz tiene manchas cafes')
                ->and($request['contents'][1]['role'])->toBe('model')
                ->and($request['contents'][1]['parts'][0]['text'])->toBe('Probablemente es un problema foliar. Revisa humedad y avance.')
                ->and($request['contents'][2]['role'])->toBe('user')
                ->and($request['contents'][2]['parts'][0]['text'])->toBe('Ahora tambien se secan las puntas');

            return Http::response([
                'candidates' => [
                    [
                        'content' => [
                            'parts' => [
                                ['text' => 'Podria ser un estres combinado. Revisa el lote hoy mismo.'],
                            ],
                        ],
                    ],
                ],
            ]);
        },
    ]);

    $conversacion = Conversacion::factory()
        ->for(User::factory(), 'usuario')
        ->create();

    $conversacion->mensajes()->createMany([
        [
            'user_id' => $conversacion->user_id,
            'rol' => 'usuario',
            'contenido' => 'Mi maiz tiene manchas cafes',
        ],
        [
            'user_id' => null,
            'rol' => 'asistente',
            'contenido' => 'Probablemente es un problema foliar. Revisa humedad y avance.',
        ],
        [
            'user_id' => $conversacion->user_id,
            'rol' => 'usuario',
            'contenido' => 'Ahora tambien se secan las puntas',
        ],
    ]);

    $respuesta = app(ServicioIAGoogle::class)->generarRespuesta('Ahora tambien se secan las puntas', $conversacion);

    expect($respuesta)->toBe('Podria ser un estres combinado. Revisa el lote hoy mismo.');
});

test('servicio ia agrega la consulta actual cuando el historial termina con placeholder de audio', function () {
    config()->set('ia.gemini.api_key', 'gemini-test-key');
    config()->set('ia.gemini.modelo', 'gemini-test-model');
    config()->set('ia.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta');

    Http::preventStrayRequests();
    Http::fake([
        'https://generativelanguage.googleapis.com/*' => function (Request $request) {
            expect($request['contents'])->toHaveCount(3)
                ->and($request['contents'][0]['role'])->toBe('user')
                ->and($request['contents'][0]['parts'][0]['text'])->toBe('Audio adjunto.')
                ->and($request['contents'][1]['role'])->toBe('model')
                ->and($request['contents'][1]['parts'][0]['text'])->toContain('Estoy transcribiendo tu audio')
                ->and($request['contents'][2]['role'])->toBe('user')
                ->and($request['contents'][2]['parts'][0]['text'])->toBe('Mi café tiene unas manchas amarillas.');

            return Http::response([
                'candidates' => [
                    [
                        'content' => [
                            'parts' => [
                                ['text' => 'Podría ser un problema foliar en café.'],
                            ],
                        ],
                    ],
                ],
            ]);
        },
    ]);

    $conversacion = Conversacion::factory()
        ->for(User::factory(), 'usuario')
        ->create();

    $conversacion->mensajes()->createMany([
        [
            'user_id' => $conversacion->user_id,
            'rol' => 'usuario',
            'contenido' => 'Audio adjunto.',
        ],
        [
            'user_id' => null,
            'rol' => 'asistente',
            'contenido' => 'Estoy transcribiendo tu audio. En un momento tendré la respuesta.',
        ],
    ]);

    $respuesta = app(ServicioIAGoogle::class)->generarRespuesta('Mi café tiene unas manchas amarillas.', $conversacion);

    expect($respuesta)->toContain('problema foliar');
});

test('servicio ia devuelve mensaje claro cuando gemini responde vacio', function () {
    config()->set('ia.gemini.api_key', 'gemini-test-key');
    config()->set('ia.gemini.modelo', 'gemini-test-model');
    config()->set('ia.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta');

    Http::preventStrayRequests();
    Http::fake([
        'https://generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [
                [
                    'content' => [
                        'parts' => [],
                    ],
                ],
            ],
        ]),
    ]);

    $conversacion = Conversacion::factory()->for(User::factory(), 'usuario')->create();

    $respuesta = app(ServicioIAGoogle::class)->generarRespuesta('Consulta sobre cafe', $conversacion);

    expect($respuesta)->toContain('No pude generar una respuesta');
});

test('servicio ia devuelve mensaje claro cuando gemini alcanza rate limit', function () {
    config()->set('ia.gemini.api_key', 'gemini-test-key');
    config()->set('ia.gemini.modelo', 'gemini-test-model');
    config()->set('ia.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta');

    Log::spy();
    Http::preventStrayRequests();
    Http::fake([
        'https://generativelanguage.googleapis.com/*' => Http::response([
            'error' => [
                'message' => 'Quota exceeded. Resource exhausted.',
            ],
        ], 429),
    ]);

    $conversacion = Conversacion::factory()->for(User::factory(), 'usuario')->create();

    $respuesta = app(ServicioIAGoogle::class)->generarRespuesta('Consulta sobre maiz', $conversacion);

    expect($respuesta)->toBe('Gemini alcanzó su límite temporal de consultas. Intenta de nuevo en un momento.');

    Log::shouldHaveReceived('warning')
        ->once()
        ->withArgs(function (string $message, array $context) use ($conversacion): bool {
            return $message === 'Gemini provider error'
                && $context['status_code'] === 429
                && $context['conversation_id'] === $conversacion->id
                && $context['provider_error'] === 'quota exceeded. resource exhausted.';
        });
});

test('servicio ia devuelve mensaje claro cuando la autenticacion de gemini falla', function () {
    config()->set('ia.gemini.api_key', 'gemini-test-key');
    config()->set('ia.gemini.modelo', 'gemini-test-model');
    config()->set('ia.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta');

    Log::spy();
    Http::preventStrayRequests();
    Http::fake([
        'https://generativelanguage.googleapis.com/*' => Http::response([
            'error' => [
                'message' => 'Invalid API key',
            ],
        ], 401),
    ]);

    $conversacion = Conversacion::factory()->for(User::factory(), 'usuario')->create();

    $respuesta = app(ServicioIAGoogle::class)->generarRespuesta('Consulta sobre cafe', $conversacion);

    expect($respuesta)->toBe('No pude obtener una respuesta del asistente en este momento. Intenta de nuevo en breve.');

    Log::shouldHaveReceived('warning')
        ->once()
        ->withArgs(function (string $message, array $context): bool {
            return $message === 'Gemini provider error'
                && $context['status_code'] === 401
                && $context['provider_error'] === 'invalid api key';
        });
});

test('servicio ia devuelve mensaje temporal cuando hay timeout o falla de red', function () {
    config()->set('ia.gemini.api_key', 'gemini-test-key');
    config()->set('ia.gemini.modelo', 'gemini-test-model');
    config()->set('ia.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta');

    Log::spy();
    Http::preventStrayRequests();
    Http::fake([
        'https://generativelanguage.googleapis.com/*' => function () {
            throw new ConnectionException('cURL error 28: Operation timed out');
        },
    ]);

    $conversacion = Conversacion::factory()->for(User::factory(), 'usuario')->create();

    $respuesta = app(ServicioIAGoogle::class)->generarRespuesta('Consulta sobre sandia', $conversacion);

    expect($respuesta)->toBe('El servicio de IA no respondió a tiempo o está temporalmente inestable. Intenta de nuevo en breve.');

    Log::shouldHaveReceived('warning')
        ->once()
        ->withArgs(function (string $message, array $context) use ($conversacion): bool {
            return $message === 'Gemini connection error'
                && $context['conversation_id'] === $conversacion->id
                && $context['message_preview'] === 'cURL error 28: Operation timed out';
        });
});

test('servicio ia devuelve mensaje de configuracion ssl cuando falla certificado', function () {
    config()->set('ia.gemini.api_key', 'gemini-test-key');
    config()->set('ia.gemini.modelo', 'gemini-test-model');
    config()->set('ia.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta');

    Log::spy();
    Http::preventStrayRequests();
    Http::fake([
        'https://generativelanguage.googleapis.com/*' => function () {
            throw new ConnectionException('SSL certificate problem: unable to get local issuer certificate');
        },
    ]);

    $conversacion = Conversacion::factory()->for(User::factory(), 'usuario')->create();

    $respuesta = app(ServicioIAGoogle::class)->generarRespuesta('Consulta sobre sandia', $conversacion);

    expect($respuesta)->toBe('El servicio de IA no respondió a tiempo o está temporalmente inestable. Intenta de nuevo en breve.');

    Log::shouldHaveReceived('warning')
        ->once()
        ->withArgs(function (string $message, array $context) use ($conversacion): bool {
            return $message === 'Gemini connection error'
                && $context['conversation_id'] === $conversacion->id
                && str_contains($context['message_preview'], 'certificate');
        });
});

test('servicio ia devuelve mensaje generico cuando el proveedor falla', function () {
    config()->set('ia.gemini.api_key', 'gemini-test-key');
    config()->set('ia.gemini.modelo', 'gemini-test-model');
    config()->set('ia.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta');

    Log::spy();
    Http::preventStrayRequests();
    Http::fake([
        'https://generativelanguage.googleapis.com/*' => Http::response([
            'error' => [
                'message' => 'Malformed request payload',
            ],
        ], 400),
    ]);

    $conversacion = Conversacion::factory()->for(User::factory(), 'usuario')->create();

    $respuesta = app(ServicioIAGoogle::class)->generarRespuesta('Consulta sobre frijol', $conversacion);

    expect($respuesta)->toBe('No pude obtener una respuesta de Gemini en este momento. Intenta de nuevo en breve.');
});

test('analizarImagenes sin api key devuelve fallback con requiere_asesor_humano true', function () {
    config()->set('ia.gemini.api_key', null);

    $servicio = app(ServicioIAGoogle::class);
    $conversacion = Conversacion::factory()->for(User::factory(), 'usuario')->create();

    $resultado = $servicio->analizarImagenes('foto de planta', $conversacion, [
        ['mime_type' => 'image/jpeg', 'data' => base64_encode('fake-image-bytes')],
    ]);

    expect($resultado['requiere_asesor_humano'])->toBeTrue()
        ->and($resultado['nivel_confianza'])->toBe(0)
        ->and($resultado['cultivo_detectado'])->toBeNull()
        ->and($resultado['respuesta_texto'])->toContain('No pude analizar la imagen');
});

test('analizarImagenes parsea correctamente json valido de gemini', function () {
    config()->set('ia.gemini.api_key', 'gemini-test-key');
    config()->set('ia.gemini.modelo', 'gemini-test-model');
    config()->set('ia.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta');

    Http::preventStrayRequests();
    Http::fake([
        'https://generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [[
                'content' => [
                    'parts' => [[
                        'text' => json_encode([
                            'cultivo_detectado' => 'Maiz',
                            'problema_detectado' => 'Pudricion de raiz',
                            'nivel_confianza' => 72,
                            'nivel_gravedad' => 'medio',
                            'accion_sugerida' => 'Reducir riego y aplicar fungicida.',
                            'requiere_asesor_humano' => false,
                            'respuesta_texto' => 'Se observa posible pudricion de raiz en maiz.',
                        ]),
                    ]],
                ],
            ]],
        ]),
    ]);

    $servicio = app(ServicioIAGoogle::class);
    $conversacion = Conversacion::factory()->for(User::factory(), 'usuario')->create();

    $resultado = $servicio->analizarImagenes('revisa esta foto', $conversacion, [
        ['mime_type' => 'image/jpeg', 'data' => base64_encode('fake')],
    ]);

    expect($resultado['cultivo_detectado'])->toBe('maíz')
        ->and($resultado['problema_detectado'])->toBe('Pudricion de raiz')
        ->and($resultado['nivel_confianza'])->toBe(72)
        ->and($resultado['nivel_gravedad'])->toBe('medio')
        ->and($resultado['requiere_asesor_humano'])->toBeFalse()
        ->and($resultado['respuesta_texto'])->toContain('pudricion de raiz');
});

test('analizarImagenes marca requiere_asesor_humano true cuando confianza es baja', function () {
    config()->set('ia.gemini.api_key', 'gemini-test-key');
    config()->set('ia.gemini.modelo', 'gemini-test-model');
    config()->set('ia.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta');

    Http::preventStrayRequests();
    Http::fake([
        'https://generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [[
                'content' => [
                    'parts' => [[
                        'text' => json_encode([
                            'cultivo_detectado' => 'Frijol',
                            'problema_detectado' => null,
                            'nivel_confianza' => 30,
                            'nivel_gravedad' => 'bajo',
                            'accion_sugerida' => null,
                            'requiere_asesor_humano' => false,
                            'respuesta_texto' => 'No pude identificar el problema con certeza.',
                        ]),
                    ]],
                ],
            ]],
        ]),
    ]);

    $servicio = app(ServicioIAGoogle::class);
    $conversacion = Conversacion::factory()->for(User::factory(), 'usuario')->create();

    $resultado = $servicio->analizarImagenes('revisa', $conversacion, [
        ['mime_type' => 'image/jpeg', 'data' => base64_encode('fake')],
    ]);

    expect($resultado['requiere_asesor_humano'])->toBeTrue()
        ->and($resultado['nivel_confianza'])->toBe(30);
});

test('analizarImagenes marca requiere_asesor_humano true cuando gravedad es alta', function () {
    config()->set('ia.gemini.api_key', 'gemini-test-key');
    config()->set('ia.gemini.modelo', 'gemini-test-model');
    config()->set('ia.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta');

    Http::preventStrayRequests();
    Http::fake([
        'https://generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [[
                'content' => [
                    'parts' => [[
                        'text' => json_encode([
                            'cultivo_detectado' => 'Sandia',
                            'problema_detectado' => 'Virus del mosaico',
                            'nivel_confianza' => 80,
                            'nivel_gravedad' => 'alto',
                            'accion_sugerida' => 'Retire las plantas afectadas de inmediato.',
                            'requiere_asesor_humano' => false,
                            'respuesta_texto' => 'Posible virus del mosaico con alta gravedad.',
                        ]),
                    ]],
                ],
            ]],
        ]),
    ]);

    $servicio = app(ServicioIAGoogle::class);
    $conversacion = Conversacion::factory()->for(User::factory(), 'usuario')->create();

    $resultado = $servicio->analizarImagenes('revisa', $conversacion, [
        ['mime_type' => 'image/jpeg', 'data' => base64_encode('fake')],
    ]);

    expect($resultado['requiere_asesor_humano'])->toBeTrue()
        ->and($resultado['nivel_gravedad'])->toBe('alto');
});

test('analizarImagenes aplica fallback completo cuando detecta cultivo fuera del catalogo vigente', function () {
    config()->set('ia.gemini.api_key', 'gemini-test-key');
    config()->set('ia.gemini.modelo', 'gemini-test-model');
    config()->set('ia.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta');

    Http::preventStrayRequests();
    Http::fake([
        'https://generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [[
                'content' => [
                    'parts' => [[
                        'text' => json_encode([
                            'cultivo_detectado' => 'Aguacate',
                            'problema_detectado' => 'Mancha foliar',
                            'nivel_confianza' => 82,
                            'nivel_gravedad' => 'medio',
                            'accion_sugerida' => 'Monitorear lote.',
                            'requiere_asesor_humano' => false,
                            'respuesta_texto' => 'Se observa mancha foliar en hojas.',
                        ]),
                    ]],
                ],
            ]],
        ]),
    ]);

    $servicio = app(ServicioIAGoogle::class);
    $conversacion = Conversacion::factory()->for(User::factory(), 'usuario')->create();

    $resultado = $servicio->analizarImagenes('revisa', $conversacion, [
        ['mime_type' => 'image/jpeg', 'data' => base64_encode('fake')],
    ]);

    expect($resultado['cultivo_detectado'])->toBeNull()
        ->and($resultado['problema_detectado'])->toBeNull()
        ->and($resultado['nivel_confianza'])->toBe(0)
        ->and($resultado['nivel_gravedad'])->toBeNull()
        ->and($resultado['accion_sugerida'])->toBeNull()
        ->and($resultado['requiere_asesor_humano'])->toBeTrue()
        ->and($resultado['respuesta_texto'])->toBe('Por el momento solo puedo ayudarte con café, melón, sandía, maíz y frijol.');
});

test('analizarImagenes con cultivo no identificable no cae en fallback de catalogo y pide mejor evidencia', function () {
    config()->set('ia.gemini.api_key', 'gemini-test-key');
    config()->set('ia.gemini.modelo', 'gemini-test-model');
    config()->set('ia.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta');

    Http::preventStrayRequests();
    Http::fake([
        'https://generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [[
                'content' => [
                    'parts' => [[
                        'text' => json_encode([
                            'cultivo_detectado' => null,
                            'problema_detectado' => null,
                            'nivel_confianza' => 0,
                            'nivel_gravedad' => null,
                            'accion_sugerida' => null,
                            'requiere_asesor_humano' => false,
                            'respuesta_texto' => 'No se distingue bien el cultivo.',
                        ]),
                    ]],
                ],
            ]],
        ]),
    ]);

    $servicio = app(ServicioIAGoogle::class);
    $conversacion = Conversacion::factory()->for(User::factory(), 'usuario')->create();

    $resultado = $servicio->analizarImagenes('revisa', $conversacion, [
        ['mime_type' => 'image/jpeg', 'data' => base64_encode('fake')],
    ]);

    expect($resultado['respuesta_texto'])->not->toBe('Por el momento solo puedo ayudarte con café, melón, sandía, maíz y frijol.')
        ->and($resultado['respuesta_texto'])->toContain('No pude confirmar el cultivo')
        ->and($resultado['accion_sugerida'])->toContain('foto mas cercana')
        ->and($resultado['cultivo_detectado'])->toBeNull()
        ->and($resultado['problema_detectado'])->toBeNull()
        ->and($resultado['nivel_gravedad'])->toBeNull()
        ->and($resultado['nivel_confianza'])->toBe(0);
});

test('analizarImagenes trata "no identificable" como evidencia insuficiente y no como cultivo fuera de catalogo', function () {
    config()->set('ia.gemini.api_key', 'gemini-test-key');
    config()->set('ia.gemini.modelo', 'gemini-test-model');
    config()->set('ia.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta');

    Http::preventStrayRequests();
    Http::fake([
        'https://generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [[
                'content' => [
                    'parts' => [[
                        'text' => json_encode([
                            'cultivo_detectado' => 'No identificable',
                            'problema_detectado' => 'Tizon',
                            'nivel_confianza' => 61,
                            'nivel_gravedad' => 'medio',
                            'accion_sugerida' => 'Aplicar control.',
                            'requiere_asesor_humano' => false,
                            'respuesta_texto' => 'No se puede identificar el cultivo en la imagen.',
                        ]),
                    ]],
                ],
            ]],
        ]),
    ]);

    $servicio = app(ServicioIAGoogle::class);
    $conversacion = Conversacion::factory()->for(User::factory(), 'usuario')->create();

    $resultado = $servicio->analizarImagenes('revisa', $conversacion, [
        ['mime_type' => 'image/jpeg', 'data' => base64_encode('fake')],
    ]);

    expect($resultado['respuesta_texto'])->toContain('No pude confirmar el cultivo')
        ->and($resultado['respuesta_texto'])->not->toContain('solo puedo ayudarte con')
        ->and($resultado['cultivo_detectado'])->toBeNull()
        ->and($resultado['problema_detectado'])->toBeNull()
        ->and($resultado['nivel_gravedad'])->toBeNull()
        ->and($resultado['nivel_confianza'])->toBe(0);
});

test('analizarImagenes suaviza lenguaje absoluto y evita dosis o marca en recomendaciones quimicas', function () {
    config()->set('ia.gemini.api_key', 'gemini-test-key');
    config()->set('ia.gemini.modelo', 'gemini-test-model');
    config()->set('ia.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta');

    Http::preventStrayRequests();
    Http::fake([
        'https://generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [[
                'content' => [
                    'parts' => [[
                        'text' => json_encode([
                            'cultivo_detectado' => 'Maiz',
                            'problema_detectado' => 'Roya',
                            'nivel_confianza' => 73,
                            'nivel_gravedad' => 'medio',
                            'accion_sugerida' => 'Aplica fungicida marca MaxPower a 2 ml/L cada 7 dias.',
                            'requiere_asesor_humano' => false,
                            'respuesta_texto' => 'Se observa claramente roya. Definitivamente aplica fungicida.',
                        ]),
                    ]],
                ],
            ]],
        ]),
    ]);

    $servicio = app(ServicioIAGoogle::class);
    $conversacion = Conversacion::factory()->for(User::factory(), 'usuario')->create();

    $resultado = $servicio->analizarImagenes('revisa', $conversacion, [
        ['mime_type' => 'image/jpeg', 'data' => base64_encode('fake')],
    ]);

    expect($resultado['respuesta_texto'])->not->toContain('se observa claramente')
        ->and($resultado['respuesta_texto'])->not->toContain('Definitivamente')
        ->and($resultado['respuesta_texto'])->toContain('la imagen sugiere')
        ->and($resultado['accion_sugerida'])->not->toContain('2 ml/L')
        ->and($resultado['accion_sugerida'])->not->toContain('cada 7 dias')
        ->and($resultado['accion_sugerida'])->not->toContain('marca MaxPower')
        ->and($resultado['accion_sugerida'])->toContain('producto autorizado');
});

test('sintetizarAudioRespuesta usa modelo tts y devuelve wav reproducible', function () {
    config()->set('ia.gemini.api_key', 'gemini-test-key');
    config()->set('ia.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta');
    config()->set('ia.gemini.tts.modelo', 'gemini-3.1-flash-tts-preview');
    config()->set('ia.gemini.tts.voice', 'Kore');
    config()->set('ia.gemini.tts.timeout', 20);
    config()->set('ia.gemini.tts.retries', 1);

    Http::preventStrayRequests();
    Http::fake([
        'https://generativelanguage.googleapis.com/*' => function (Request $request) {
            expect($request->url())->toContain('/models/gemini-3.1-flash-tts-preview:generateContent');
            expect($request['generationConfig']['responseModalities'][0])->toBe('AUDIO');
            expect($request['generationConfig']['speechConfig']['voiceConfig']['prebuiltVoiceConfig']['voiceName'])->toBe('Kore');
            expect($request['contents'][0]['parts'][0]['text'])->toContain('### TRANSCRIPT');
            expect($request['contents'][0]['parts'][0]['text'])->toContain('Esta es una respuesta de prueba.');

            return Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [[
                            'inlineData' => [
                                'mimeType' => 'audio/pcm',
                                'data' => base64_encode('pcm-audio-bytes'),
                            ],
                        ]],
                    ],
                ]],
            ]);
        },
    ]);

    $conversacion = Conversacion::factory()->for(User::factory(), 'usuario')->create();
    $resultado = app(ServicioIAGoogle::class)->sintetizarAudioRespuesta('Esta es una respuesta de prueba.', $conversacion);

    $audioWav = (string) ($resultado['audio_wav'] ?? '');

    expect($resultado['error'])->toBeNull()
        ->and($resultado['mime_type'])->toBe('audio/wav')
        ->and($resultado['extension'])->toBe('wav')
        ->and(str_starts_with($audioWav, 'RIFF'))->toBeTrue()
        ->and(str_contains($audioWav, 'WAVE'))->toBeTrue()
        ->and(str_ends_with($audioWav, 'pcm-audio-bytes'))->toBeTrue();
});

test('sintetizarAudioRespuesta devuelve fallback cuando ocurre error de conexion', function () {
    config()->set('ia.gemini.api_key', 'gemini-test-key');
    config()->set('ia.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta');
    config()->set('ia.gemini.tts.modelo', 'gemini-3.1-flash-tts-preview');
    config()->set('ia.gemini.tts.voice', 'Kore');
    config()->set('ia.gemini.tts.timeout', 20);
    config()->set('ia.gemini.tts.retries', 1);

    Http::preventStrayRequests();
    Http::fake([
        'https://generativelanguage.googleapis.com/*' => function () {
            throw new ConnectionException('cURL error 28: Operation timed out');
        },
    ]);

    $conversacion = Conversacion::factory()->for(User::factory(), 'usuario')->create();
    $resultado = app(ServicioIAGoogle::class)->sintetizarAudioRespuesta('Prueba de reintento.', $conversacion);

    expect($resultado['audio_wav'])->toBeNull()
        ->and($resultado['mime_type'])->toBeNull()
        ->and($resultado['extension'])->toBeNull()
        ->and($resultado['error'])->toContain('No pude generar el audio');
});

test('sintetizarAudioRespuesta devuelve fallback legible cuando proveedor falla', function () {
    config()->set('ia.gemini.api_key', 'gemini-test-key');
    config()->set('ia.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta');
    config()->set('ia.gemini.tts.modelo', 'gemini-3.1-flash-tts-preview');
    config()->set('ia.gemini.tts.voice', 'Kore');
    config()->set('ia.gemini.tts.timeout', 20);
    config()->set('ia.gemini.tts.retries', 0);

    Http::preventStrayRequests();
    Http::fake([
        'https://generativelanguage.googleapis.com/*' => Http::response([
            'error' => [
                'message' => 'This model is currently experiencing high demand. Please try again later.',
            ],
        ], 503),
    ]);

    $conversacion = Conversacion::factory()->for(User::factory(), 'usuario')->create();
    $resultado = app(ServicioIAGoogle::class)->sintetizarAudioRespuesta('Prueba de error.', $conversacion);

    expect($resultado['audio_wav'])->toBeNull()
        ->and($resultado['mime_type'])->toBeNull()
        ->and($resultado['extension'])->toBeNull()
        ->and($resultado['error'])->toBe('No pude generar el audio en este momento. Intenta de nuevo en breve.');
});
