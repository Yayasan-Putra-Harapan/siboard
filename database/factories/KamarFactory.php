<?php

namespace Database\Factories;

use App\Models\Gedung;
use App\Models\Kamar;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Kamar>
 */
class KamarFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'gedung_id' => Gedung::factory(),
            'nama' => fake()->unique()->bothify('K-##?'),
            'lantai' => fake()->numberBetween(1, 3),
            'kapasitas' => 4,
            'is_active' => true,
        ];
    }
}
