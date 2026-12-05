<?php

namespace App\Services\MasterData;

use App\Enums\JenisGedung;
use App\Models\Gedung;
use App\Services\MasterData\Data\BangunanMaster;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Menulis bangunan Master Data ke tabel cermin `gedung`.
 *
 * Master Data memiliki kode, nama, unit (hanya dipakai menentukan cakupan, tidak disimpan), dan area
 * bangunan. SiBoard memiliki jenis, peruntukan (putra/putri), musyrif, kamar, dan status aktif. Bangunan
 * baru masuk sebagai gedung aktif (jenis asrama untuk unit Boarding, sekolah untuk unit lain).
 *
 * Area (poligon presensi), lihat terapkanArea():
 *  - Bangunan punya area di Master Data -> poligon mengikuti Master Data dan dikunci di SiBoard.
 *  - Area belum diisi di Master Data -> poligon yang digambar di SiBoard dipertahankan (cadangan).
 *  - Area dihapus di Master Data (sebelumnya dipakai) -> poligon ikut dihapus.
 *  - Master Data versi lama yang belum mengirim `area` -> poligon tidak disentuh.
 */
final class CerminGedung
{
    public function simpan(BangunanMaster $b, RingkasanSinkron $catat): ?Gedung
    {
        $dalamCakupan = PemetaanPengguna::unitCocok($b->unitKode, 'unit_gedung');

        $gedung = Gedung::query()->where('master_bangunan_id', $b->id)->first();
        $ditautkan = false;

        if ($gedung === null && $dalamCakupan) {
            $gedung = Gedung::query()->whereNull('master_bangunan_id')->where('kode', $b->kode)->first();
            $ditautkan = $gedung !== null;
        }

        if ($gedung === null && ! $dalamCakupan) {
            $catat->tambah('dilewati');

            return null;
        }

        $baru = $gedung === null;
        $gedung ??= new Gedung([
            'jenis' => $this->jenisAwal($b),
            'keterangan' => $b->keterangan,
            'is_active' => true,
        ]);
        $aktifSebelumnya = $baru ? true : $gedung->is_active;

        $gedung->forceFill([
            'master_bangunan_id' => $b->id,
            'kode' => $b->kode,
            'nama' => $b->nama,
        ]);
        $this->terapkanArea($gedung, $b, $catat);
        $areaBerubah = ! $baru && $gedung->isDirty('poligon');

        if (! $dalamCakupan) {
            $gedung->is_active = false;
        }

        $berubah = $gedung->isDirty();
        $gedung->synced_at = now();

        try {
            $gedung->save();
        } catch (UniqueConstraintViolationException) {
            $catat->konflik("Bangunan {$b->kode} - {$b->nama} (ID Master Data {$b->id}): kode sudah dipakai gedung lain di SiBoard.");

            return null;
        }

        if ($areaBerubah) {
            $catat->tambah('area_diperbarui');
        }

        if ($aktifSebelumnya && ! $gedung->is_active) {
            $catat->tambah('dinonaktifkan');
        }

        $catat->tambah(match (true) {
            $baru => 'dibuat',
            $ditautkan => 'ditautkan',
            $berubah => 'diperbarui',
            default => 'tetap',
        });

        return $gedung;
    }

    /**
     * Gedung tertaut yang bangunannya sudah tidak ada di Master Data dinonaktifkan (kamar &
     * riwayat tetap tersimpan). Sinkronisasi tidak pernah mengaktifkan gedung kembali secara
     * otomatis; itu keputusan pengelola.
     *
     * @param  list<int>  $idTerlihat
     */
    public function tandaiYangHilang(array $idTerlihat, RingkasanSinkron $catat): void
    {
        $hilang = Gedung::query()
            ->whereNotNull('master_bangunan_id')
            ->whereNotIn('master_bangunan_id', $idTerlihat)
            ->where('is_active', true)
            ->get();

        foreach ($hilang as $gedung) {
            $gedung->forceFill(['is_active' => false, 'synced_at' => now()])->save();
            $catat->tambah('hilang');
            $catat->tambah('dinonaktifkan');
        }
    }

    private function terapkanArea(Gedung $gedung, BangunanMaster $b, RingkasanSinkron $catat): void
    {
        if (! $b->areaDikirim) {
            return;
        }

        if ($b->areaGalat !== null) {
            $catat->konflik("Area bangunan {$b->kode} - {$b->nama} (ID Master Data {$b->id}) tidak bisa dipakai: {$b->areaGalat}. Area gedung di SiBoard tidak diubah.");

            return;
        }

        if ($b->area !== null) {
            $gedung->poligon = $b->area;
            $gedung->area_dari_master = true;

            return;
        }

        // Area dihapus di Master Data: poligon yang dulu berasal dari sana ikut dihapus.
        if ($gedung->area_dari_master) {
            $gedung->poligon = null;
            $gedung->area_dari_master = false;
        }
    }

    private function jenisAwal(BangunanMaster $b): JenisGedung
    {
        $jenjangAsrama = config('master_data.jenjang_asrama', ['BOARDING']);
        $jenjangAsrama = is_array($jenjangAsrama) ? $jenjangAsrama : [];

        return in_array(strtoupper((string) $b->unitJenjang), $jenjangAsrama, true)
            ? JenisGedung::Asrama
            : JenisGedung::Sekolah;
    }
}
