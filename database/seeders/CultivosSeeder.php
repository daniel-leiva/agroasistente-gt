<?php

namespace Database\Seeders;

use App\Models\Cultivo;
use Illuminate\Database\Seeder;

class CultivosSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $cultivos = [
            [
                'nombre' => 'café',
                'slug' => 'cafe',
                'variantes' => [],
            ],
            [
                'nombre' => 'melón',
                'slug' => 'melon',
                'variantes' => [],
            ],
            [
                'nombre' => 'sandía',
                'slug' => 'sandia',
                'variantes' => [],
            ],
            [
                'nombre' => 'maíz',
                'slug' => 'maiz',
                'variantes' => [
                    ['nombre' => 'blanco', 'slug' => 'blanco'],
                    ['nombre' => 'amarillo', 'slug' => 'amarillo'],
                ],
            ],
            [
                'nombre' => 'frijol',
                'slug' => 'frijol',
                'variantes' => [
                    ['nombre' => 'negro', 'slug' => 'negro'],
                ],
            ],
        ];

        foreach ($cultivos as $datosCultivo) {
            $cultivo = Cultivo::query()->updateOrCreate(
                ['slug' => $datosCultivo['slug']],
                [
                    'nombre' => $datosCultivo['nombre'],
                    'activo' => true,
                ],
            );

            foreach ($datosCultivo['variantes'] as $datosVariante) {
                $cultivo->variantes()->updateOrCreate(
                    ['slug' => $datosVariante['slug']],
                    [
                        'nombre' => $datosVariante['nombre'],
                        'activo' => true,
                    ],
                );
            }
        }
    }
}
