<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\User;
use App\Services\Master\LayananPengguna;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use RuntimeException;

/**
 * Akun admin lokal pertama. Satu-satunya seeder yang boleh dijalankan di produksi:
 *
 *   php artisan db:seed --class=AdminSeeder --force
 *
 * Akun Master Data tidak pernah berperan admin (peran mereka mengikuti Master Data), jadi server baru
 * butuh satu akun lokal untuk memberi peran pengelola/admin. Identitasnya dari config('asrama.admin_awal')
 * (ADMIN_AWAL_* di .env); kata sandinya harus lolos aturan kata sandi aplikasi (produksi minimal 12 karakter).
 * Di luar produksi, nilai kosong diganti akun demo admin@siboard.test / password.
 *
 * Aman diulang: tidak membuat apa-apa bila sudah ada admin aktif.
 */
class AdminSeeder extends Seeder
{
    public const EMAIL_DEMO = 'admin@siboard.test';

    public function run(LayananPengguna $pengguna): void
    {
        $ada = User::query()->where('role', Role::Admin)->where('is_active', true)->orderBy('id')->first();
        if ($ada !== null) {
            $this->command?->line("  Lewati admin awal: sudah ada admin aktif ({$ada->email}).");

            return;
        }

        $produksi = app()->isProduction();
        $email = Str::lower(trim((string) config('asrama.admin_awal.email')));
        $sandi = (string) config('asrama.admin_awal.password');

        if (! $produksi) {
            $email = $email !== '' ? $email : self::EMAIL_DEMO;
            $sandi = $sandi !== '' ? $sandi : 'password';
        }

        if ($email === '' || $sandi === '') {
            throw new RuntimeException('Isi ADMIN_AWAL_EMAIL dan ADMIN_AWAL_PASSWORD di .env (lalu php artisan config:clear) sebelum membuat admin pertama.');
        }

        $cek = Validator::make(
            ['email' => $email, 'password' => $sandi],
            ['email' => ['email'], 'password' => [Password::defaults()]],
        );
        if ($cek->fails()) {
            throw new RuntimeException('Admin awal ditolak: '.implode(' ', $cek->errors()->all()));
        }

        if (User::query()->where('email', $email)->exists()) {
            throw new RuntimeException("Email {$email} sudah dipakai akun lain. Naikkan akun itu menjadi admin lewat menu Pengguna, atau pakai email lain.");
        }

        $admin = $pengguna->simpanLokal([
            'name' => (string) config('asrama.admin_awal.nama', 'Admin Yayasan'),
            'email' => $email,
            'password' => $sandi,
            'role' => Role::Admin,
            'is_active' => true,
        ])->data;

        $this->command?->info("  Admin awal dibuat: {$admin->email}.");
    }
}
