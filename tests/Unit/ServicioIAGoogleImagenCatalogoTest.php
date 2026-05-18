<?php

use App\Models\Conversacion;
use App\Models\User;
use App\Services\IA\ServicioIAGoogle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

test('imagen-only con cultivo_detectado cafe o café no cae en fallback', function (string $cultivoDetectadoEntrada) {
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
                            'cultivo_detectado' => $cultivoDetectadoEntrada,
                            'problema_detectado' => 'Mancha foliar',
                            'nivel_confianza' => 77,
                            'nivel_gravedad' => 'medio',
                            'accion_sugerida' => 'Monitorear y retirar hojas muy afectadas.',
                            'requiere_asesor_humano' => false,
                            'respuesta_texto' => 'La imagen sugiere un problema en el cultivo.',
                        ]),
                    ]],
                ],
            ]],
        ]),
    ]);

    $servicio = app(ServicioIAGoogle::class);
    $conversacion = Conversacion::factory()->for(User::factory(), 'usuario')->create();

    $resultado = $servicio->analizarImagenes('revisa mi cultivo', $conversacion, [
        ['mime_type' => 'image/jpeg', 'data' => base64_encode('fake')],
    ]);

    expect($resultado['cultivo_detectado'])->toBe('café')
        ->and($resultado['problema_detectado'])->toBe('Mancha foliar')
        ->and($resultado['nivel_gravedad'])->toBe('medio')
        ->and($resultado['nivel_confianza'])->toBe(77)
        ->and($resultado['respuesta_texto'])->not->toContain('solo puedo ayudarte con');
})->with(['Cafe', 'café']);

test('imagen-only con cultivo_detectado maiz variantes no cae en fallback', function (string $cultivoDetectadoEntrada, string $cultivoEsperado) {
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
                            'cultivo_detectado' => $cultivoDetectadoEntrada,
                            'problema_detectado' => 'Roya',
                            'nivel_confianza' => 79,
                            'nivel_gravedad' => 'medio',
                            'accion_sugerida' => 'Monitorear avance.',
                            'requiere_asesor_humano' => false,
                            'respuesta_texto' => 'La imagen sugiere presencia de roya.',
                        ]),
                    ]],
                ],
            ]],
        ]),
    ]);

    $servicio = app(ServicioIAGoogle::class);
    $conversacion = Conversacion::factory()->for(User::factory(), 'usuario')->create();

    $resultado = $servicio->analizarImagenes('revisa mi maiz', $conversacion, [
        ['mime_type' => 'image/jpeg', 'data' => base64_encode('fake')],
    ]);

    expect($resultado['cultivo_detectado'])->toBe($cultivoEsperado)
        ->and($resultado['respuesta_texto'])->not->toContain('solo puedo ayudarte con');
})->with([
    ['Maiz', 'maíz'],
    ['maíz', 'maíz'],
    ['maiz amarillo', 'maíz amarillo'],
    ['maíz amarillo', 'maíz amarillo'],
]);

test('imagen-only normaliza sandia o sandía a sandía', function (string $cultivoDetectadoEntrada) {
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
                            'cultivo_detectado' => $cultivoDetectadoEntrada,
                            'problema_detectado' => 'Mildiu',
                            'nivel_confianza' => 70,
                            'nivel_gravedad' => 'medio',
                            'accion_sugerida' => 'Monitorear lote.',
                            'requiere_asesor_humano' => false,
                            'respuesta_texto' => 'La imagen sugiere mildiu.',
                        ]),
                    ]],
                ],
            ]],
        ]),
    ]);

    $servicio = app(ServicioIAGoogle::class);
    $conversacion = Conversacion::factory()->for(User::factory(), 'usuario')->create();

    $resultado = $servicio->analizarImagenes('revisa mi sandia', $conversacion, [
        ['mime_type' => 'image/jpeg', 'data' => base64_encode('fake')],
    ]);

    expect($resultado['cultivo_detectado'])->toBe('sandía')
        ->and($resultado['respuesta_texto'])->not->toContain('solo puedo ayudarte con');
})->with(['Sandia', 'sandía']);

test('imagen de cultivo fuera de catalogo aplica fallback total', function () {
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
                            'cultivo_detectado' => 'Tomate',
                            'problema_detectado' => 'Tizon',
                            'nivel_confianza' => 84,
                            'nivel_gravedad' => 'alto',
                            'accion_sugerida' => 'Aplicar fungicida.',
                            'requiere_asesor_humano' => false,
                            'respuesta_texto' => 'Se observa tizÃ³n en tomate.',
                        ]),
                    ]],
                ],
            ]],
        ]),
    ]);

    $servicio = app(ServicioIAGoogle::class);
    $conversacion = Conversacion::factory()->for(User::factory(), 'usuario')->create();

    $resultado = $servicio->analizarImagenes('que tiene mi cafe', $conversacion, [
        ['mime_type' => 'image/jpeg', 'data' => base64_encode('fake')],
    ]);

    expect($resultado['cultivo_detectado'])->toBeNull()
        ->and($resultado['problema_detectado'])->toBeNull()
        ->and($resultado['nivel_confianza'])->toBe(0)
        ->and($resultado['nivel_gravedad'])->toBeNull()
        ->and($resultado['accion_sugerida'])->toBeNull()
        ->and($resultado['requiere_asesor_humano'])->toBeTrue()
        ->and($resultado['respuesta_texto'])->toContain('solo puedo ayudarte con');
});

test('imagen-only no cae en fallback por falso positivo narrativo si cultivo estructurado es soportado', function () {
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
                            'cultivo_detectado' => 'Cafe',
                            'problema_detectado' => 'Mancha foliar',
                            'nivel_confianza' => 82,
                            'nivel_gravedad' => 'medio',
                            'accion_sugerida' => 'Monitorear.',
                            'requiere_asesor_humano' => false,
                            'respuesta_texto' => 'La imagen corresponde a tomate y no a cafe.',
                        ]),
                    ]],
                ],
            ]],
        ]),
    ]);

    $servicio = app(ServicioIAGoogle::class);
    $conversacion = Conversacion::factory()->for(User::factory(), 'usuario')->create();

    $resultado = $servicio->analizarImagenes('que tiene mi cafe', $conversacion, [
        ['mime_type' => 'image/jpeg', 'data' => base64_encode('fake')],
    ]);

    expect($resultado['cultivo_detectado'])->toBe('café')
        ->and($resultado['problema_detectado'])->toBe('Mancha foliar')
        ->and($resultado['nivel_confianza'])->toBe(82)
        ->and($resultado['nivel_gravedad'])->toBe('medio')
        ->and($resultado['respuesta_texto'])->toContain('tomate');
});
