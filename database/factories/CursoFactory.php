<?php

namespace Database\Factories;

use App\Models\Curso;
use Illuminate\Database\Eloquent\Factories\Factory;

class CursoFactory extends Factory
{
    public function definition(): array
    {
        return [
            'sigla' => 'IF'.fake()->unique()->numberBetween(1000, 9999),
            'nombre_curso' => fake()->sentence(3),
            'creditos' => fake()->numberBetween(1, 6),
        ];
    }
}
