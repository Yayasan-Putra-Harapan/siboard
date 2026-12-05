<?php

namespace App\Services\Presensi;

use App\Enums\KategoriPresensi;
use App\Models\HariLibur;
use App\Support\Hasil;
use Illuminate\Database\Eloquent\Collection;

/** Hari libur presensi (admin & pengelola). Sesi kategori itu pada rentangnya tidak wajib. */
final class LayananHariLibur
{
    /**
     * Libur yang belum lewat dulu (terdekat di atas), lalu yang sudah lewat (terbaru dulu).
     *
     * @return Collection<int, HariLibur>
     */
    public function daftar(): Collection
    {
        $hariIni = now()->format('Y-m-d');

        return HariLibur::query()
            ->orderByRaw('selesai < ? ASC', [$hariIni])
            ->orderByRaw('CASE WHEN selesai >= ? THEN mulai END ASC', [$hariIni])
            ->orderByDesc('mulai')
            ->limit(200)
            ->get();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return Hasil<HariLibur>
     */
    public function simpan(array $data): Hasil
    {
        $libur = HariLibur::query()->create($this->normalisasi($data));

        return new Hasil("Hari libur \"{$libur->keterangan}\" disimpan.", $libur);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return Hasil<HariLibur>
     */
    public function perbarui(HariLibur $libur, array $data): Hasil
    {
        $libur->update($this->normalisasi($data));

        return new Hasil("Hari libur \"{$libur->keterangan}\" diperbarui.", $libur);
    }

    /** @return Hasil<null> */
    public function hapus(HariLibur $libur): Hasil
    {
        $libur->delete();

        return new Hasil("Hari libur \"{$libur->keterangan}\" dihapus. Sesi pada tanggal itu kembali wajib.");
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{mulai: string, selesai: string, keterangan: string, kategori: list<string>}
     */
    private function normalisasi(array $data): array
    {
        return [
            'mulai' => (string) $data['mulai'],
            'selesai' => (string) ($data['selesai'] ?? $data['mulai']),
            'keterangan' => trim((string) $data['keterangan']),
            // Libur SiBoard selalu untuk siswa asrama (libur pegawai diatur di aplikasi Presensi Pegawai).
            'kategori' => [KategoriPresensi::Siswa->value],
        ];
    }
}
