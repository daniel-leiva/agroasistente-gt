<?php

use App\Models\Cultivo;
use Database\Seeders\CultivosSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('seeder de cultivos carga catalogo base y variantes vigentes', function () {
    $this->seed(CultivosSeeder::class);

    $cultivos = Cultivo::query()
        ->with('variantes')
        ->orderBy('slug')
        ->get();

    expect($cultivos)->toHaveCount(5)
        ->and($cultivos->pluck('slug')->all())->toBe([
            'cafe',
            'frijol',
            'maiz',
            'melon',
            'sandia',
        ]);

    $maiz = $cultivos->firstWhere('slug', 'maiz');
    $frijol = $cultivos->firstWhere('slug', 'frijol');

    expect($maiz)->not()->toBeNull()
        ->and($maiz?->variantes->pluck('slug')->all())->toEqualCanonicalizing(['blanco', 'amarillo'])
        ->and($frijol)->not()->toBeNull()
        ->and($frijol?->variantes->pluck('slug')->all())->toEqualCanonicalizing(['negro']);

    expect($cultivos->whereIn('slug', ['cafe', 'melon', 'sandia'])->sum(fn (Cultivo $cultivo): int => $cultivo->variantes->count()))
        ->toBe(0);
});
