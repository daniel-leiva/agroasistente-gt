<?php

namespace Database\Factories;

use App\Enums\EstadoConversacion;
use App\Models\Conversacion;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Conversacion>
 */
class ConversacionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'titulo' => fake()->optional(0.7)->sentence(4),
            'estado' => EstadoConversacion::Activa,
        ];
    }

    public function archivada(): static
    {
        return $this->state(['estado' => EstadoConversacion::Archivada]);
    }
}
