<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Enums\StatusSinkronisasi;
use App\Services\Master\LayananPengguna;
use App\Services\MasterData\FakeMasterDataClient;
use App\Services\MasterData\Sinkronisasi;
use Database\Seeders\Concerns\DataDemo;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Akun siswa/pegawai dan gedung demo, masuk lewat jalur yang sama dengan data sungguhan: sinkronisasi
 * Master Data, hanya sumbernya fixture (database/fixtures/master-data), apa pun MDM_DRIVER-nya.
 *
 * Yang ikut tersalin mengikuti cakupan MDM_UNIT_* di .env. Dengan bawaan (BOARDING):
 *   - 30 siswa aktif unit BOARDING (siswa lulus, mutasi, terhapus, dan unit SMA dilewati);
 *   - 4 pegawai BOARDING: Ahmad Fauzi & Siti Aminah (musyrif, dari roles Master Data), Hasan Basri
 *     (staf), Rahmat Hidayat (staf + guru → guru);
 *   - 8 bangunan (GDG-SMA membawa area dari Master Data).
 *
 * Satu-satunya peran yang diberikan di SiBoard: Hasan Basri dinaikkan admin menjadi pengelola.
 */
class MasterDataDemoSeeder extends Seeder
{
    use DataDemo;

    public function run(LayananPengguna $pengguna): void
    {
        $this->pastikanBukanProduksi();
        $admin = $this->admin();

        // Selalu dari fixture: data demo tidak boleh bergantung pada server Master Data.
        $fixture = new FakeMasterDataClient(
            (string) config('master_data.fixtures'),
            (string) config('master_data.fake_password'),
        );
        $riwayat = app()->make(Sinkronisasi::class, ['client' => $fixture])
            ->jalankan(Sinkronisasi::BAGIAN, 'seeder', $admin);

        if ($riwayat->status !== StatusSinkronisasi::Sukses) {
            throw new RuntimeException("Sinkronisasi fixture Master Data gagal: {$riwayat->pesan}");
        }

        // Musyrif ditentukan Master Data (roles memuat "musyrif"); dicek supaya fixture yang berubah ketahuan.
        foreach ([self::MUSYRIF_PUTRA, self::MUSYRIF_PUTRI] as $id) {
            $musyrif = $this->akun($id);
            if ($musyrif->role !== Role::Musyrif) {
                throw new RuntimeException("{$musyrif->name} seharusnya musyrif menurut fixture Master Data, tetapi tersalin sebagai {$musyrif->role->label()}.");
            }
        }

        // Pengelola adalah hak akses khusus SiBoard: diberikan admin, tidak ditimpa sinkronisasi.
        $pengguna->perbarui($this->akun(self::PENGELOLA), $admin, ['role' => Role::Pengelola->value]);

        $this->command?->line('  Master Data (fixture): '.$riwayat->pesan);
    }
}
