<?php

namespace App\Services\Master;

use App\Exceptions\AksiDitolak;
use App\Models\Gedung;
use App\Models\Presensi;
use App\Support\Hasil;
use App\Support\Poligon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Gedung & area. Gedung hasil sinkronisasi Master Data dilengkapi di sini (jenis, peruntukan,
 * musyrif, status aktif); gedung yang tidak tercatat di Master Data boleh dibuat lokal. Poligon
 * gedung yang bangunannya sudah punya area di Master Data mengikuti Master Data (baca-saja).
 */
final class LayananGedung
{
    /**
     * Semua gedung (jumlahnya sedikit, tanpa paginasi), lengkap dengan poligon & keterisian.
     *
     * @return Collection<int, Gedung>
     */
    public function daftar(): Collection
    {
        return Gedung::query()
            ->with('musyrif:id,name')
            ->withCount(['kamar', 'penghuniAktif'])
            ->withSum('kamar', 'kapasitas')
            ->orderBy('jenis')
            ->orderBy('kode')
            ->get();
    }

    public function muat(Gedung $gedung): Gedung
    {
        return $gedung
            ->load('musyrif:id,name')
            ->loadCount(['kamar', 'penghuniAktif'])
            ->loadSum('kamar', 'kapasitas');
    }

    /**
     * @param  array<string, mixed>  $data
     * @return Hasil<Gedung>
     */
    public function simpan(array $data): Hasil
    {
        $gedung = DB::transaction(function () use ($data) {
            $gedung = Gedung::query()->create(Arr::except($data, 'musyrif_ids'));
            $gedung->musyrif()->sync($data['musyrif_ids'] ?? []);

            return $gedung;
        });

        return new Hasil(
            "Gedung {$gedung->nama} ditambahkan. Atur area poligonnya agar bisa dipakai presensi.",
            $this->muat($gedung),
        );
    }

    /**
     * @param  array<string, mixed>  $data
     * @return Hasil<Gedung>
     */
    public function perbarui(Gedung $gedung, array $data): Hasil
    {
        DB::transaction(function () use ($data, $gedung) {
            $gedung->update(Arr::except($data, 'musyrif_ids'));
            $gedung->musyrif()->sync($data['musyrif_ids'] ?? []);
        });

        return new Hasil("Gedung {$gedung->nama} diperbarui.", $this->muat($gedung));
    }

    /** @return Hasil<null> */
    public function hapus(Gedung $gedung): Hasil
    {
        if ($gedung->dariMaster()) {
            throw new AksiDitolak("Gedung {$gedung->nama} berasal dari Master Data dan akan muncul lagi saat sinkronisasi. Nonaktifkan saja, atau hapus bangunannya di Master Data.");
        }

        if ($gedung->kamar()->exists()) {
            throw new AksiDitolak("Gedung {$gedung->nama} masih memiliki kamar. Hapus kamarnya dulu atau nonaktifkan gedung.");
        }

        $sesi = $gedung->sesiPresensi()->orderBy('nama')->pluck('nama');
        if ($sesi->isNotEmpty()) {
            throw new AksiDitolak("Gedung {$gedung->nama} masih menjadi lokasi sesi presensi: {$sesi->implode(', ')}. Lepaskan dari sesi itu dulu.");
        }

        if (Presensi::query()->where('gedung_id', $gedung->id)->exists()) {
            throw new AksiDitolak("Gedung {$gedung->nama} sudah tercatat di riwayat presensi. Nonaktifkan saja supaya riwayatnya tetap ada.");
        }

        $gedung->delete();

        return new Hasil("Gedung {$gedung->nama} dihapus.");
    }

    /**
     * Simpan area (poligon) gedung. Array kosong menghapus area.
     *
     * @param  array<int, array<int, float|int|string>>  $mentah
     * @return Hasil<Gedung>
     */
    public function simpanArea(Gedung $gedung, array $mentah): Hasil
    {
        if ($gedung->areaTerkunci()) {
            throw new AksiDitolak("Area {$gedung->nama} mengikuti bangunan di Master Data. Ubah lewat menu Bangunan → Area di Master Data, lalu jalankan sinkronisasi.");
        }

        $titik = Poligon::normalisasi($mentah);

        if ($titik === []) {
            $gedung->update(['poligon' => null]);

            return new Hasil(
                "Area {$gedung->nama} dihapus. Presensi di gedung ini tidak bisa dilakukan sampai area diatur lagi.",
                $this->muat($gedung),
            );
        }

        if (count($titik) < 3) {
            throw ValidationException::withMessages(['poligon' => 'Area minimal terdiri dari 3 titik.']);
        }

        if (Poligon::berpotonganSendiri($titik)) {
            throw ValidationException::withMessages(['poligon' => 'Sisi area saling berpotongan. Periksa urutan titik (harus mengelilingi lahan).']);
        }

        $gedung->update(['poligon' => $titik]);

        return new Hasil("Area {$gedung->nama} disimpan (".count($titik).' titik).', $this->muat($gedung));
    }
}
