<?php

namespace App\Services\Presensi;

use App\Enums\KategoriPresensi;
use App\Exceptions\AksiDitolak;
use App\Models\Gedung;
use App\Models\Presensi;
use App\Models\SesiPresensi;
use App\Support\Hari;
use App\Support\Hasil;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Kelola sesi presensi (admin & pengelola). Dua sesi aktif dianggap bentrok bila dipakai kelompok
 * yang sama, pada hari yang sama, jamnya beririsan, dan peruntukannya tidak saling meniadakan
 * (putra vs putri boleh bersamaan). Bentrok ditolak supaya satu orang tidak diwajibkan hadir di
 * dua tempat sekaligus.
 */
final class LayananSesiPresensi
{
    /** @return Collection<int, SesiPresensi> */
    public function daftar(): Collection
    {
        return SesiPresensi::query()
            ->with('gedung:id,kode,nama,jenis,poligon,is_active')
            ->orderByDesc('is_active')
            ->urutJam()
            ->get();
    }

    /**
     * Pilihan lokasi: semua gedung, beserta tanda punya area & aktif untuk peringatan di form.
     *
     * @return list<array{value: string, label: string, kode: string, jenis: string, punya_area: bool, is_active: bool}>
     */
    public function opsiGedung(): array
    {
        $hasil = [];
        foreach (Gedung::query()->orderBy('jenis')->orderBy('nama')->get() as $g) {
            $hasil[] = [
                'value' => (string) $g->id,
                'label' => $g->nama,
                'kode' => $g->kode,
                'jenis' => $g->jenis->label(),
                'punya_area' => $g->punyaArea(),
                'is_active' => $g->is_active,
            ];
        }

        return $hasil;
    }

    /**
     * @param  array<string, mixed>  $data  hasil SesiPresensiRequest
     * @return Hasil<SesiPresensi>
     */
    public function simpan(array $data): Hasil
    {
        $nilai = $this->normalisasi($data);
        $this->pastikanTidakBentrok($nilai);

        $sesi = DB::transaction(function () use ($nilai, $data) {
            $sesi = SesiPresensi::query()->create($nilai);
            $sesi->gedung()->sync($this->idGedung($data));

            return $sesi;
        });

        return new Hasil("Sesi {$sesi->nama} ditambahkan.", $sesi->load('gedung'));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return Hasil<SesiPresensi>
     */
    public function perbarui(SesiPresensi $sesi, array $data): Hasil
    {
        $nilai = $this->normalisasi($data);
        $this->pastikanTidakBentrok($nilai, $sesi->id);

        DB::transaction(function () use ($sesi, $nilai, $data) {
            $sesi->update($nilai);
            $sesi->gedung()->sync($this->idGedung($data));
        });

        return new Hasil("Sesi {$sesi->nama} diperbarui.", $sesi->load('gedung'));
    }

    /** @return Hasil<null> */
    public function hapus(SesiPresensi $sesi): Hasil
    {
        // Riwayat & rekap merujuk sesi ini; cukup dinonaktifkan supaya tidak hilang.
        $jumlah = Presensi::query()->where('sesi_presensi_id', $sesi->id)->count();
        if ($jumlah > 0) {
            throw new AksiDitolak("Sesi {$sesi->nama} sudah punya {$jumlah} catatan presensi. Nonaktifkan saja supaya riwayatnya tetap ada.");
        }

        $sesi->delete();

        return new Hasil("Sesi {$sesi->nama} dihapus.");
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{nama: string, kategori: list<string>, hari: list<int>, jam_mulai: string, jam_selesai: string, batas_tepat_waktu: string|null, peruntukan: string|null, keterangan: string|null, is_active: bool}
     */
    private function normalisasi(array $data): array
    {
        /** @var array<mixed> $hari */
        $hari = $data['hari'];

        $batas = $data['batas_tepat_waktu'] ?? null;
        $peruntukan = $data['peruntukan'] ?? null;
        $keterangan = $data['keterangan'] ?? null;

        return [
            'nama' => trim((string) $data['nama']),
            // Sesi SiBoard selalu untuk siswa asrama (presensi pegawai ada di aplikasi Presensi Pegawai).
            'kategori' => [KategoriPresensi::Siswa->value],
            'hari' => Hari::normalisasi($hari),
            'jam_mulai' => (string) $data['jam_mulai'],
            'jam_selesai' => (string) $data['jam_selesai'],
            'batas_tepat_waktu' => is_string($batas) && $batas !== '' ? $batas : null,
            'peruntukan' => is_string($peruntukan) && $peruntukan !== '' ? $peruntukan : null,
            'keterangan' => is_string($keterangan) && trim($keterangan) !== '' ? trim($keterangan) : null,
            'is_active' => (bool) $data['is_active'],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<int>
     */
    private function idGedung(array $data): array
    {
        /** @var array<mixed> $id */
        $id = $data['gedung_ids'];

        return array_values(array_unique(array_map('intval', $id)));
    }

    /**
     * @param  array{nama: string, kategori: list<string>, hari: list<int>, jam_mulai: string, jam_selesai: string, peruntukan: string|null, is_active: bool}  $nilai
     *
     * @throws ValidationException
     */
    private function pastikanTidakBentrok(array $nilai, ?int $kecuali = null): void
    {
        if (! $nilai['is_active']) {
            return;
        }

        // Jendela [buka, tutup) beririsan bila buka A < tutup B dan buka B < tutup A.
        $calon = SesiPresensi::query()
            ->aktif()
            ->when($kecuali !== null, fn ($q) => $q->whereKeyNot($kecuali))
            ->where('jam_mulai', '<', $nilai['jam_selesai'])
            ->where('jam_selesai', '>', $nilai['jam_mulai'])
            ->urutJam()
            ->get();

        foreach ($calon as $lain) {
            $hariSama = array_values(array_intersect($nilai['hari'], array_map('intval', $lain->hari)));
            $peruntukanBeda = $nilai['peruntukan'] !== null && $lain->peruntukan !== null && $nilai['peruntukan'] !== $lain->peruntukan;

            if ($hariSama === [] || $peruntukanBeda) {
                continue;
            }

            throw ValidationException::withMessages([
                'jam_mulai' => "Bentrok dengan sesi \"{$lain->nama}\" ({$lain->labelJam()}, ".Hari::label($hariSama).'). '
                    .'Geser jamnya, ubah hari atau peruntukannya, atau nonaktifkan salah satu sesi.',
            ]);
        }
    }
}
