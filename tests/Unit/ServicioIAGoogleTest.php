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

    expect($respuesta)->toContain('falta configurar la clave de Gemini');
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
        'contenido' => 'Tengo hongos en tomate',
    ]);

    $respuesta = app(ServicioIAGoogle::class)->generarRespuesta('Tengo hongos en tomate', $conversacion);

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

    $respuesta = app(ServicioIAGoogle::class)->generarRespuesta('Mi tomate tiene puntitos blancos', $conversacion);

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
                                ['text' => '¿Necesitas ayuda con plaga, enfermedad o manejo del tomate?'],
                            ],
                        ],
                    ],
                ],
            ]);
        },
    ]);

    $conversacion = Conversacion::factory()->for(User::factory(), 'usuario')->create();

    $respuesta = app(ServicioIAGoogle::class)->generarRespuesta('tomate', $conversacion);

    expect($respuesta)->toBe('¿Necesitas ayuda con plaga, enfermedad o manejo del tomate?');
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

    expect($respuesta)->toContain('configuracion de Gemini necesita revisarse');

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

    $respuesta = app(ServicioIAGoogle::class)->generarRespuesta('Consulta sobre tomate', $conversacion);

    expect($respuesta)->toBe('El servicio de IA no respondio a tiempo o esta temporalmente inestable. Intenta de nuevo en breve.');

    Log::shouldHaveReceived('warning')
        ->once()
        ->withArgs(function (string $message, array $context) use ($conversacion): bool {
            return $message === 'Gemini connection error'
                && $context['conversation_id'] === $conversacion->id
                && $context['message_preview'] === 'cURL error 28: Operation timed out';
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
