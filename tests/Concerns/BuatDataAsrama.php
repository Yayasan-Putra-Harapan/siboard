<?php

namespace Tests\Concerns;

use App\Enums\TingkatPelanggaran;
use App\Models\Gedung;
use App\Models\Kamar;
use App\Models\KategoriPelanggaran;
use App\Models\PenghuniKamar;
use App\Models\User;

/**
 * Penyusun data uji asrama: gedung, kamar, penempatan, dan musyrif binaan.
 */
trait BuatDataAsrama
{
    protected function gedungAsrama(?string $peruntukan = null): Gedung
    {
        return Gedung::factory()->asrama($peruntukan)->create();
    }

    protected function kamarDi(Gedung $gedung, int $kapasitas = 4): Kamar
    {
        return Kamar::factory()->for($gedung)->create(['kapasitas' => $kapasitas]);
    }

    protected function tempatkan(User $siswa, Kamar $kamar): PenghuniKamar
    {
        return $kamar->penghuni()->create([
            'user_id' => $siswa->id,
            'tanggal_masuk' => now()->subMonth()->format('Y-m-d'),
        ]);
    }

    /** Siswa yang sudah menghuni kamar di gedung tersebut. */
    protected function siswaDi(Gedung $gedung, ?string $jenisKelamin = null): User
    {
        $siswa = User::factory()->siswa($jenisKelamin ?? $gedung->peruntukan)->create();
        $this->tempatkan($siswa, $this->kamarDi($gedung));

        return $siswa;
    }

    protected function musyrifUntuk(Gedung $gedung): User
    {
        $musyrif = User::factory()->musyrif()->create();
        $gedung->musyrif()->attach($musyrif);

        return $musyrif;
    }

    protected function kategoriPelanggaran(int $poin = 10): KategoriPelanggaran
    {
        return KategoriPelanggaran::query()->create([
            'nama' => 'Keluar tanpa izin',
            'tingkat' => TingkatPelanggaran::Sedang,
            'poin' => $poin,
        ]);
    }
}
