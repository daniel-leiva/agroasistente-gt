<?php

use App\Models\Conversacion;
use App\Models\User;
use App\Services\IA\ServicioIAGoogle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

test('imagen de cultivo soportado conserva diagnostico normal', function () {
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
                            'nivel_confianza' => 77,
                            'nivel_gravedad' => 'medio',
                            'accion_sugerida' => 'Aplicar control preventivo.',
                            'requiere_asesor_humano' => false,
                            'respuesta_texto' => 'Se observa roya en maiz.',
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

    expect($resultado['cultivo_detectado'])->toBe('maiz')
        ->and($resultado['problema_detectado'])->toBe('Roya')
        ->and($resultado['nivel_gravedad'])->toBe('medio')
        ->and($resultado['nivel_confianza'])->toBe(77)
        ->and($resultado['respuesta_texto'])->toContain('roya');
});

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

test('imagen cae a fallback total si narrativa menciona cultivo fuera de catalogo aunque cultivo estructurado sea soportado', function () {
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

    expect($resultado['cultivo_detectado'])->toBeNull()
        ->and($resultado['problema_detectado'])->toBeNull()
        ->and($resultado['nivel_confianza'])->toBe(0)
        ->and($resultado['nivel_gravedad'])->toBeNull()
        ->and($resultado['accion_sugerida'])->toBeNull()
        ->and($resultado['requiere_asesor_humano'])->toBeTrue()
        ->and($resultado['respuesta_texto'])->toContain('solo puedo ayudarte con');
});
