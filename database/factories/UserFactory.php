<?php

namespace Database\Factories;

use App\Enums\Role;
use App\Enums\StatusMaster;
use App\Models\User;
use App\Services\MasterData\PemetaanPengguna;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'role' => Role::Karyawan,
            'kategori' => Role::Karyawan->kategoriBawaan(),
            'is_active' => true,
        ];
    }

    public function role(Role $role): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => $role,
            'kategori' => $role->kategoriBawaan(),
        ]);
    }

    public function admin(): static
    {
        return $this->role(Role::Admin);
    }

    public function pengelola(): static
    {
        return $this->role(Role::Pengelola);
    }

    public function musyrif(): static
    {
        return $this->role(Role::Musyrif);
    }

    public function guru(): static
    {
        return $this->role(Role::Guru);
    }

    public function siswa(?string $jenisKelamin = null): static
    {
        return $this->role(Role::Siswa)->state(fn (array $attributes) => [
            'nomor_induk' => fake()->unique()->numerify('2026####'),
            'jenis_kelamin' => $jenisKelamin ?? fake()->randomElement(['L', 'P']),
        ]);
    }

    public function nonaktif(): static
    {
        return $this->state(fn (array $attributes) => ['is_active' => false]);
    }

    /**
     * Akun cermin Master Data (tanpa kata sandi lokal). Panggil setelah state peran, mis.
     * User::factory()->siswa()->dariMaster().
     */
    public function dariMaster(?int $masterUserId = null): static
    {
        return $this->state(function (array $attributes) use ($masterUserId) {
            $role = $attributes['role'] ?? null;
            $siswa = $role === Role::Siswa;
            $id = $masterUserId ?? fake()->unique()->numberBetween(1000, 999999);

            return [
                'master_user_id' => $id,
                'master_siswa_id' => $siswa ? $id : null,
                'master_karyawan_id' => $siswa ? null : $id,
                // Email & nomor HP akun Master Data tidak disimpan di SiBoard.
                'email' => null,
                'no_hp' => null,
                'password' => null,
                'status_master' => StatusMaster::Aktif,
                // Peran menurut Master Data (siswa/guru/karyawan/musyrif); pengelola/admin bukan dari sana.
                'peran_master' => $role instanceof Role && PemetaanPengguna::peranTurunanMaster($role) ? $role : null,
                'synced_at' => now(),
            ];
        });
    }
}
