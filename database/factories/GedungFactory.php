<?php

namespace Database\Factories;

use App\Enums\JenisGedung;
use App\Models\Gedung;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Gedung>
 */
class GedungFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'kode' => fake()->unique()->bothify('G-###'),
            'nama' => 'Gedung '.fake()->unique()->word(),
            'jenis' => JenisGedung::Asrama,
            'peruntukan' => null,
            'poligon' => null,
            'is_active' => true,
        ];
    }

    public function asrama(?string $peruntukan = null): static
    {
        return $this->state(fn () => ['jenis' => JenisGedung::Asrama, 'peruntukan' => $peruntukan]);
    }

    public function jenis(JenisGedung $jenis): static
    {
        return $this->state(fn () => ['jenis' => $jenis, 'peruntukan' => null]);
    }

    /**
     * Persegi kecil (±40 m) di sekitar titik tengah, cukup untuk uji geofencing.
     */
    public function denganArea(float $lat = -7.4245, float $lng = 109.2302, float $setengahSisi = 0.0002): static
    {
        return $this->state(fn () => ['poligon' => [
            [$lat - $setengahSisi, $lng - $setengahSisi],
            [$lat - $setengahSisi, $lng + $setengahSisi],
            [$lat + $setengahSisi, $lng + $setengahSisi],
            [$lat + $setengahSisi, $lng - $setengahSisi],
        ]]);
    }
}
