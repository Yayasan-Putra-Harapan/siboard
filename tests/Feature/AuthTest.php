<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_mengembalikan_token_yang_bisa_dipakai(): void
    {
        $user = User::factory()->musyrif()->create(['email' => 'musyrif@contoh.test']);

        $respons = $this->postJson('/api/v1/auth/login', [
            'email' => 'MUSYRIF@contoh.test', // email tidak peka huruf besar
            'password' => 'password',
            'perangkat' => 'android',
        ])->assertOk()
            ->assertJsonPath('token_type', 'Bearer')
            ->assertJsonPath('user.role', 'musyrif')
            ->assertJsonPath('user.can.petugasAsrama', true);

        $this->assertSame('android', $user->tokens()->sole()->name);

        $this->withToken((string) $respons->json('token'))
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.id', $user->id);
    }

    public function test_kata_sandi_salah_ditolak(): void
    {
        $user = User::factory()->create();

        $this->postJson('/api/v1/auth/login', ['login' => $user->email, 'password' => 'salah'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('login');
    }

    public function test_akun_nonaktif_tidak_bisa_login(): void
    {
        $user = User::factory()->nonaktif()->create();

        $this->postJson('/api/v1/auth/login', ['login' => $user->email, 'password' => 'password'])
            ->assertJsonValidationErrors('login');

        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_tanpa_token_ditolak(): void
    {
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_logout_mencabut_token_perangkat_ini_saja(): void
    {
        $user = User::factory()->create();
        $tokenWeb = $user->createToken('web')->plainTextToken;
        $user->createToken('android');

        $this->withToken($tokenWeb)->postJson('/api/v1/auth/logout')->assertOk();

        $this->assertSame(['android'], $user->tokens()->pluck('name')->all());
    }

    public function test_token_akun_yang_dinonaktifkan_langsung_ditolak_dan_dicabut(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('web')->plainTextToken;

        $user->update(['is_active' => false]);

        $this->withToken($token)->getJson('/api/v1/auth/me')->assertUnauthorized();
        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_admin_menonaktifkan_akun_mencabut_semua_tokennya(): void
    {
        $admin = User::factory()->admin()->create();
        $guru = User::factory()->guru()->create();
        $guru->createToken('web');
        $guru->createToken('android');

        $this->masukSebagai($admin)->putJson("/api/v1/pengguna/{$guru->id}", [
            'name' => $guru->name, 'email' => $guru->email, 'role' => 'guru', 'is_active' => false,
        ])->assertOk();

        $this->assertSame(0, $guru->tokens()->count());
    }

    public function test_ganti_kata_sandi_mengeluarkan_perangkat_lain(): void
    {
        $user = User::factory()->create();
        $tokenIni = $user->createToken('web')->plainTextToken;
        $user->createToken('android');

        $this->withToken($tokenIni)->putJson('/api/v1/auth/password', [
            'kata_sandi_lama' => 'salah', 'password' => 'baru-12345', 'password_confirmation' => 'baru-12345',
        ])->assertJsonValidationErrors('kata_sandi_lama');

        $this->withToken($tokenIni)->putJson('/api/v1/auth/password', [
            'kata_sandi_lama' => 'password', 'password' => 'baru-12345', 'password_confirmation' => 'baru-12345',
        ])->assertOk();

        $this->assertSame(['web'], $user->tokens()->pluck('name')->all());
    }

    public function test_pengguna_mengubah_profilnya_sendiri(): void
    {
        $user = User::factory()->create();

        $this->masukSebagai($user)->putJson('/api/v1/auth/profil', [
            'name' => 'Nama Baru', 'email' => 'Baru@Contoh.test', 'no_hp' => '0812',
        ])->assertOk()->assertJsonPath('data.email', 'baru@contoh.test');
    }
}
