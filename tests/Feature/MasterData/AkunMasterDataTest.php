<?php

namespace Tests\Feature\MasterData;

use App\Enums\Role;
use App\Enums\StatusMaster;
use App\Models\Gedung;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuatDataAsrama;
use Tests\TestCase;

/**
 * Data yang dikelola Master Data tidak bisa diubah di SiBoard.
 */
class AkunMasterDataTest extends TestCase
{
    use BuatDataAsrama, RefreshDatabase;

    /** @return array<string, mixed> */
    private function formulir(User $u, array $ubah = []): array
    {
        return array_replace([
            'name' => $u->name, 'email' => $u->email, 'role' => $u->role->value, 'kategori' => $u->kategori?->value,
            'nomor_induk' => $u->nomor_induk, 'jenis_kelamin' => $u->jenis_kelamin, 'no_hp' => $u->no_hp,
            'is_active' => $u->is_active, 'password' => '',
        ], $ubah);
    }

    public function test_admin_hanya_mengatur_peran_akun_master(): void
    {
        $guru = User::factory()->guru()->dariMaster()->create();
        $this->masukSebagai(User::factory()->admin()->create());

        // Musyrif ditetapkan di Master Data; di SiBoard pegawai hanya bisa dinaikkan jadi pengelola/admin.
        $this->putJson("/api/v1/pengguna/{$guru->id}", $this->formulir($guru, ['role' => 'musyrif']))
            ->assertJsonValidationErrors(['role' => 'mengikuti Master Data']);
        $this->putJson("/api/v1/pengguna/{$guru->id}", $this->formulir($guru, ['role' => 'pengelola']))
            ->assertOk()
            ->assertJsonPath('data.role', 'pengelola')
            ->assertJsonPath('data.peran_master', 'guru')
            ->assertJsonPath('data.peran_boleh', ['guru', 'pengelola', 'admin'])
            ->assertJsonPath('data.kategori', null)
            ->assertJsonPath('data.sumber', 'master');

        $this->putJson("/api/v1/pengguna/{$guru->id}", $this->formulir($guru, ['name' => 'Ganti Nama']))
            ->assertJsonValidationErrors(['name' => 'dikelola Master Data']);
        $this->putJson("/api/v1/pengguna/{$guru->id}", $this->formulir($guru, ['is_active' => false]))
            ->assertJsonValidationErrors('is_active');
        $this->putJson("/api/v1/pengguna/{$guru->id}", $this->formulir($guru, ['password' => 'sandi-baru-123']))
            ->assertJsonValidationErrors('password');
        $this->putJson("/api/v1/pengguna/{$guru->id}", $this->formulir($guru, ['no_hp' => '0899']))
            ->assertJsonValidationErrors('no_hp');

        // Dikembalikan ke peran Master Data.
        $this->putJson("/api/v1/pengguna/{$guru->id}", $this->formulir($guru->refresh(), ['role' => 'guru']))->assertOk();

        $guru->refresh();
        $this->assertSame(Role::Guru, $guru->role);
        $this->assertTrue($guru->is_active);
    }

    public function test_peran_harus_sesuai_identitas_master(): void
    {
        $siswa = User::factory()->siswa()->dariMaster()->create();
        $guru = User::factory()->guru()->dariMaster()->create();
        $this->masukSebagai(User::factory()->admin()->create());

        $this->putJson("/api/v1/pengguna/{$siswa->id}", $this->formulir($siswa, ['role' => 'musyrif']))
            ->assertJsonValidationErrors(['role' => 'hanya bisa berperan siswa']);
        $this->putJson("/api/v1/pengguna/{$guru->id}", $this->formulir($guru, ['role' => 'siswa', 'kategori' => 'siswa']))
            ->assertJsonValidationErrors(['role']);

        // Nomor HP siswa sekarang dikelola Master Data (siswa.no_hp), jadi tidak bisa diisi di SiBoard.
        $this->putJson("/api/v1/pengguna/{$siswa->id}", $this->formulir($siswa, ['no_hp' => '081299990000']))
            ->assertJsonValidationErrors(['no_hp' => 'dikelola Master Data']);
        $this->putJson("/api/v1/pengguna/{$siswa->id}", $this->formulir($siswa))
            ->assertOk()
            ->assertJsonPath('data.no_hp', null);
    }

    public function test_akun_master_tidak_bisa_dihapus_di_siboard(): void
    {
        $guru = User::factory()->guru()->dariMaster()->create();

        $this->masukSebagai(User::factory()->admin()->create())
            ->deleteJson("/api/v1/pengguna/{$guru->id}")
            ->assertConflict();

        $this->assertNotNull($guru->fresh());
    }

    public function test_daftar_pengguna_bisa_difilter_berdasarkan_sumber(): void
    {
        User::factory()->siswa()->dariMaster()->count(2)->create();
        $admin = User::factory()->admin()->create();

        $this->masukSebagai($admin)->getJson('/api/v1/pengguna?sumber=master')
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.sumber', 'master')
            ->assertJsonPath('data.0.peran_boleh', ['siswa']);

        $this->getJson('/api/v1/pengguna?sumber=lokal')
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $admin->id);
    }

    public function test_profil_akun_master_hanya_mengubah_kolom_milik_siboard(): void
    {
        $siswa = User::factory()->siswa()->dariMaster()->create();
        $this->masukSebagai($siswa);

        $this->putJson('/api/v1/auth/profil', ['name' => 'Nama Lain'])
            ->assertJsonValidationErrors(['name' => 'dikelola Master Data']);
        $this->putJson('/api/v1/auth/profil', ['name' => $siswa->name, 'email' => 'baru@contoh.test'])
            ->assertJsonValidationErrors(['email' => 'dikelola Master Data']);
        $this->putJson('/api/v1/auth/profil', ['name' => $siswa->name, 'no_hp' => '081277778888'])
            ->assertJsonValidationErrors(['no_hp' => 'dikelola Master Data']);

        // Mengirim ulang nilai yang sama (formulir lengkap) tetap diterima.
        $this->putJson('/api/v1/auth/profil', ['name' => $siswa->name, 'email' => '', 'no_hp' => ''])
            ->assertOk()
            ->assertJsonPath('data.email', null);

        $this->putJson('/api/v1/auth/password', [
            'kata_sandi_lama' => 'x', 'password' => 'baru-12345', 'password_confirmation' => 'baru-12345',
        ])->assertConflict()->assertJsonPath('message', fn (string $m) => str_contains($m, 'Master Data'));
    }

    public function test_kode_dan_nama_gedung_master_terkunci_tetapi_area_tetap_diatur_siboard(): void
    {
        $gedung = Gedung::factory()->asrama()->create(['master_bangunan_id' => 7, 'kode' => 'GDG-ASR-PA', 'nama' => 'Kompleks Asrama Putra']);
        $this->masukSebagai(User::factory()->pengelola()->create());
        $form = ['kode' => 'GDG-ASR-PA', 'nama' => 'Kompleks Asrama Putra', 'jenis' => 'asrama', 'peruntukan' => 'L', 'is_active' => true];

        $this->putJson("/api/v1/gedung/{$gedung->id}", [...$form, 'nama' => 'Asrama Baru'])
            ->assertJsonValidationErrors(['nama' => 'dikelola Master Data']);

        $this->putJson("/api/v1/gedung/{$gedung->id}", $form)
            ->assertOk()
            ->assertJsonPath('data.peruntukan', 'L')
            ->assertJsonPath('data.sumber', 'master')
            ->assertJsonPath('data.terkunci', ['kode', 'nama']);

        $this->putJson("/api/v1/gedung/{$gedung->id}/area", ['poligon' => [[0, 0], [0, 1], [1, 1]]])->assertOk();

        $this->deleteJson("/api/v1/gedung/{$gedung->id}")->assertConflict();
    }

    public function test_siswa_nonaktif_dari_master_tidak_bisa_ditempatkan(): void
    {
        $siswa = User::factory()->siswa('L')->dariMaster()->create(['is_active' => false, 'status_master' => StatusMaster::Mutasi]);
        $kamar = $this->kamarDi($this->gedungAsrama('L'));

        $this->masukSebagai(User::factory()->pengelola()->create())
            ->postJson("/api/v1/kamar/{$kamar->id}/penghuni", ['user_id' => $siswa->id, 'tanggal_masuk' => now()->format('Y-m-d')])
            ->assertJsonValidationErrors(['user_id' => 'Mutasi']);
    }
}
