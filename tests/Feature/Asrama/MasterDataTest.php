<?php

namespace Tests\Feature\Asrama;

use App\Enums\JenisIzin;
use App\Enums\Role;
use App\Enums\StatusIzin;
use App\Models\Gedung;
use App\Models\Izin;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuatDataAsrama;
use Tests\TestCase;

class MasterDataTest extends TestCase
{
    use BuatDataAsrama, RefreshDatabase;

    public function test_admin_menambah_akun_lokal_yang_langsung_terverifikasi(): void
    {
        $this->masukSebagai(User::factory()->admin()->create())->postJson('/api/v1/pengguna', [
            'name' => 'Ahmad Petugas',
            'email' => 'Ahmad@Contoh.test',
            'role' => 'pengelola',
            // Diabaikan: kategori presensi mengikuti peran (pengelola tidak presensi di SiBoard).
            'kategori' => 'siswa',
            'nomor_induk' => 'NIY-9999',
            'jenis_kelamin' => 'L',
            'is_active' => true,
            'password' => 'rahasia-123',
        ])->assertCreated()
            ->assertJsonPath('data.email', 'ahmad@contoh.test')
            ->assertJsonPath('data.role', 'pengelola')
            ->assertJsonPath('data.sumber', 'lokal')
            ->assertJsonStructure(['message', 'data' => ['id', 'name', 'role_label', 'kategori_label', 'terkunci']]);

        $baru = User::query()->where('email', 'ahmad@contoh.test')->firstOrFail();
        $this->assertSame(Role::Pengelola, $baru->role);
        $this->assertNull($baru->kategori);
        $this->assertNotNull($baru->email_verified_at);
        $this->assertNull($baru->master_user_id);
    }

    public function test_siswa_tidak_bisa_dibuat_sebagai_akun_lokal(): void
    {
        $this->masukSebagai(User::factory()->admin()->create())->postJson('/api/v1/pengguna', [
            'name' => 'Ahmad Siswa', 'email' => 'ahmad@contoh.test', 'role' => 'siswa', 'kategori' => 'siswa',
            'is_active' => true, 'password' => 'rahasia-123',
        ])->assertJsonValidationErrors(['role']);

        $this->assertDatabaseMissing('users', ['email' => 'ahmad@contoh.test']);
    }

    public function test_admin_tidak_bisa_menurunkan_perannya_sendiri(): void
    {
        $admin = User::factory()->admin()->create();

        $this->masukSebagai($admin)->putJson("/api/v1/pengguna/{$admin->id}", [
            'name' => $admin->name, 'email' => $admin->email, 'role' => 'guru', 'is_active' => true,
        ])->assertJsonValidationErrors('role');

        $this->assertSame(Role::Admin, $admin->fresh()?->role);
    }

    public function test_pengguna_berriwayat_tidak_bisa_dihapus(): void
    {
        $siswa = User::factory()->siswa()->create();
        $bersih = User::factory()->guru()->create();

        Izin::query()->create([
            'siswa_id' => $siswa->id, 'jenis' => JenisIzin::Keluar, 'alasan' => 'x',
            'mulai' => now(), 'rencana_kembali' => now()->addHour(),
            'status' => StatusIzin::Diajukan, 'diajukan_oleh' => $siswa->id,
        ]);

        $this->masukSebagai(User::factory()->admin()->create());

        $this->deleteJson("/api/v1/pengguna/{$siswa->id}")->assertConflict();
        $this->assertNotNull($siswa->fresh(), 'Siswa dengan riwayat izin harus tetap ada.');

        $this->deleteJson("/api/v1/pengguna/{$bersih->id}")->assertOk();
        $this->assertNull($bersih->fresh());
    }

    public function test_daftar_pengguna_bisa_difilter_dan_dipaginasi(): void
    {
        User::factory()->siswa()->count(3)->create();
        User::factory()->guru()->count(2)->create();

        $this->masukSebagai(User::factory()->admin()->create())
            ->getJson('/api/v1/pengguna?role=siswa&per_page=2')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.last_page', 2);
    }

    public function test_gedung_disimpan_bersama_musyrif_pembinanya(): void
    {
        $musyrif = User::factory()->musyrif()->create();
        $guru = User::factory()->guru()->create();
        $this->masukSebagai(User::factory()->pengelola()->create());

        $id = $this->postJson('/api/v1/gedung', [
            'kode' => 'ASR-X', 'nama' => 'Asrama X', 'jenis' => 'asrama', 'peruntukan' => 'L',
            'is_active' => true, 'musyrif_ids' => [$musyrif->id],
        ])->assertCreated()
            ->assertJsonPath('data.musyrif.0.id', $musyrif->id)
            ->json('data.id');

        // Hanya akun berperan musyrif yang boleh ditugaskan.
        $this->putJson("/api/v1/gedung/{$id}", [
            'kode' => 'ASR-X', 'nama' => 'Asrama X', 'jenis' => 'asrama', 'is_active' => true,
            'musyrif_ids' => [$guru->id],
        ])->assertJsonValidationErrors('musyrif_ids.0');
    }

    public function test_area_gedung_divalidasi_sebelum_disimpan(): void
    {
        $gedung = Gedung::factory()->create();
        $url = "/api/v1/gedung/{$gedung->id}/area";
        $this->masukSebagai(User::factory()->pengelola()->create());

        // Kurang dari 3 titik.
        $this->putJson($url, ['poligon' => [[-7.1, 109.1], [-7.2, 109.2]]])->assertJsonValidationErrors('poligon');

        // Bentuk "dasi kupu-kupu": sisi saling berpotongan.
        $this->putJson($url, ['poligon' => [[0, 0], [1, 1], [1, 0], [0, 1]]])->assertJsonValidationErrors('poligon');

        // Persegi valid; titik penutup (sama dengan titik pertama) dibuang.
        $this->putJson($url, ['poligon' => [[0, 0], [0, 1], [1, 1], [1, 0], [0, 0]]])
            ->assertOk()
            ->assertJsonPath('data.jumlah_titik', 4);

        // Array kosong menghapus area.
        $this->putJson($url, ['poligon' => []])->assertOk()->assertJsonPath('data.poligon', []);
        $this->assertNull($gedung->fresh()?->poligon);
    }

    public function test_gedung_yang_masih_punya_kamar_tidak_bisa_dihapus(): void
    {
        $gedung = $this->gedungAsrama();
        $this->kamarDi($gedung);

        $this->masukSebagai(User::factory()->pengelola()->create())
            ->deleteJson("/api/v1/gedung/{$gedung->id}")
            ->assertConflict();

        $this->assertNotNull($gedung->fresh());
    }
}
