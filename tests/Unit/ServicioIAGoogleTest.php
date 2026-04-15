<?php

use App\Contracts\ServicioIA;
use App\Models\Conversacion;
use App\Models\User;
use App\Services\IA\ServicioIAGoogle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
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

test('servicio ia devuelve mensaje claro cuando el proveedor falla', function () {
    config()->set('ia.gemini.api_key', 'gemini-test-key');
    config()->set('ia.gemini.modelo', 'gemini-test-model');
    config()->set('ia.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta');

    Http::preventStrayRequests();
    Http::fake([
        'https://generativelanguage.googleapis.com/*' => Http::response([
            'error' => [
                'message' => 'Invalid API key',
            ],
        ], 401),
    ]);

    $conversacion = Conversacion::factory()->for(User::factory(), 'usuario')->create();

    $respuesta = app(ServicioIAGoogle::class)->generarRespuesta('Consulta sobre maiz', $conversacion);

    expect($respuesta)->toContain('No pude comunicarme con el servicio de IA');
});
