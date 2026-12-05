<?php

namespace App\Services\Presensi;

use App\Enums\KategoriPresensi;
use App\Enums\KeadaanSesi;
use App\Models\HariLibur;
use App\Models\PenghuniKamar;
use App\Models\SesiPresensi;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;

/**
 * Sesi mana yang berlaku untuk siapa pada tanggal tertentu (PLAN 4.14 b, aturan "wajib"):
 *  - sesi aktif dan hari tanggal itu termasuk hari berlakunya;
 *  - akun aktif dan berkategori presensi siswa (hanya siswa asrama yang presensi di SiBoard);
 *  - bukan hari libur siswa;
 *  - menghuni kamar pada tanggal itu (sejak tanggal masuk, sebelum tanggal keluar) dan peruntukan
 *    sesi (putra/putri) cocok.
 *
 * Catatan: aturan sesi yang dipakai selalu pengaturan SEKARANG. Mengubah jam/hari sesi juga
 * mengubah cara riwayat lama dihitung (pengaturan sesi tidak diberi versi).
 */
final class JadwalSesi
{
    /**
     * Semua sesi aktif yang berlaku pada tanggal itu untuk setidaknya satu kategori yang tidak libur.
     *
     * @return Collection<int, SesiPresensi>
     */
    public function berlaku(?CarbonInterface $tanggal = null): Collection
    {
        $tanggal ??= now();
        $libur = $this->liburDalam($tanggal, $tanggal);

        return $this->sesiAktif()
            ->filter(fn (SesiPresensi $s) => $s->berlakuPada($tanggal) && array_filter(
                $s->kategori,
                fn (string $k) => $this->liburUntuk($libur, $tanggal, KategoriPresensi::from($k)) === null,
            ) !== [])
            ->values();
    }

    /**
     * Sesi yang wajib diikuti pengguna pada tanggal itu.
     *
     * @return Collection<int, SesiPresensi>
     */
    public function untuk(User $pengguna, ?CarbonInterface $tanggal = null): Collection
    {
        $tanggal ??= now();

        return $this->untukRentang($pengguna, $tanggal, $tanggal)[$tanggal->format('Y-m-d')] ?? new Collection;
    }

    /**
     * @return array<string, Collection<int, SesiPresensi>> kunci 'Y-m-d', urut tanggal
     */
    public function untukRentang(User $pengguna, CarbonInterface $dari, CarbonInterface $sampai): array
    {
        return $this->untukBanyak([$pengguna], $dari, $sampai)[$pengguna->id];
    }

    /**
     * Sesi wajib banyak pengguna sekaligus untuk setiap tanggal dalam rentang (termasuk ujungnya).
     * Sesi, hari libur, dan riwayat kamar dimuat sekali, jadi aman untuk rekap sebulan satu asrama.
     *
     * @param  iterable<User>  $pengguna
     * @return array<int, array<string, Collection<int, SesiPresensi>>> [user_id => [tanggal => sesi]]
     */
    public function untukBanyak(iterable $pengguna, CarbonInterface $dari, CarbonInterface $sampai): array
    {
        $tanggal = [];
        $akhir = $sampai->format('Y-m-d');
        for ($d = CarbonImmutable::instance($dari)->startOfDay(); $d->format('Y-m-d') <= $akhir; $d = $d->addDay()) {
            $tanggal[] = $d;
        }

        $sesiAktif = $this->sesiAktif();
        $libur = $this->liburDalam($dari, $sampai);

        $idSiswa = [];
        foreach ($pengguna as $u) {
            if ($u->kategori === KategoriPresensi::Siswa) {
                $idSiswa[] = $u->id;
            }
        }
        $penempatan = $idSiswa === [] ? collect() : PenghuniKamar::query()
            ->with('kamar.gedung')
            ->whereIn('user_id', $idSiswa)
            ->whereDate('tanggal_masuk', '<=', $akhir)
            ->where(fn ($q) => $q->whereNull('tanggal_keluar')->orWhereDate('tanggal_keluar', '>', $dari->format('Y-m-d')))
            ->orderByDesc('tanggal_masuk')
            ->get()
            ->groupBy('user_id');

        $hasil = [];
        foreach ($pengguna as $u) {
            $kategori = $u->kategori;
            $wajib = $u->is_active && $kategori !== null;
            $sesi = $wajib
                ? $sesiAktif->filter(fn (SesiPresensi $s) => $s->untukKategori($kategori))->values()
                : new Collection;
            $kamarSiswa = $penempatan->get($u->id, collect());

            $perTanggal = [];
            foreach ($tanggal as $d) {
                $hari = $d->format('Y-m-d');
                if (! $wajib || $this->liburUntuk($libur, $d, $kategori) !== null) {
                    $perTanggal[$hari] = new Collection;

                    continue;
                }

                $berlaku = $sesi->filter(fn (SesiPresensi $s) => $s->berlakuPada($d));

                // Siswa hanya wajib presensi pada hari ia menghuni kamar asrama.
                $kamar = $kamarSiswa->first(fn (PenghuniKamar $p) => $p->tanggal_masuk->format('Y-m-d') <= $hari
                    && ($p->tanggal_keluar === null || $p->tanggal_keluar->format('Y-m-d') > $hari));

                if ($kamar === null) {
                    $berlaku = new Collection;
                } else {
                    $jenisKelamin = $u->jenis_kelamin ?? $kamar->kamar->gedung->peruntukan;
                    $berlaku = $berlaku->filter(fn (SesiPresensi $s) => $s->cocokUntukJenisKelamin($jenisKelamin));
                }

                $perTanggal[$hari] = $berlaku->values();
            }

            $hasil[$u->id] = $perTanggal;
        }

        return $hasil;
    }

    /**
     * Hari libur yang mencakup tanggal itu.
     *
     * @return Collection<int, HariLibur>
     */
    public function libur(CarbonInterface $tanggal): Collection
    {
        return $this->liburDalam($tanggal, $tanggal);
    }

    /** Keterangan libur pengguna pada tanggal itu; null = bukan hari libur. */
    public function liburPengguna(User $pengguna, ?CarbonInterface $tanggal = null): ?string
    {
        $tanggal ??= now();
        if ($pengguna->kategori === null) {
            return null;
        }

        return $this->liburUntuk($this->liburDalam($tanggal, $tanggal), $tanggal, $pengguna->kategori)?->keterangan;
    }

    /**
     * Sesi pengguna yang sedang dibuka pada saat itu. Kosong = presensi belum/tidak bisa dilakukan.
     *
     * @return Collection<int, SesiPresensi>
     */
    public function dibukaUntuk(User $pengguna, ?CarbonInterface $waktu = null): Collection
    {
        $waktu ??= now();

        return $this->untuk($pengguna, $waktu)
            ->filter(fn (SesiPresensi $s) => $s->keadaan($waktu) === KeadaanSesi::Dibuka)
            ->values();
    }

    /**
     * Ringkasan sesi untuk tampilan jadwal (dasbor pengelola).
     *
     * @param  iterable<SesiPresensi>  $sesi
     * @return list<array{id: int, nama: string, jam_mulai: string|null, jam_selesai: string|null, batas_tepat_waktu: string|null, peruntukan: string|null, kategori: list<string>, lokasi: list<string>, keadaan: string, keadaan_label: string}>
     */
    public function sajikan(iterable $sesi, ?CarbonInterface $waktu = null): array
    {
        $waktu ??= now();
        $hasil = [];

        foreach ($sesi as $s) {
            $keadaan = $s->keadaan($waktu);
            $lokasi = [];
            foreach ($s->gedung as $g) {
                $lokasi[] = $g->nama;
            }

            $hasil[] = [
                'id' => $s->id,
                'nama' => $s->nama,
                'jam_mulai' => SesiPresensi::jamPendek($s->jam_mulai),
                'jam_selesai' => SesiPresensi::jamPendek($s->jam_selesai),
                'batas_tepat_waktu' => SesiPresensi::jamPendek($s->batas_tepat_waktu),
                'peruntukan' => $s->peruntukan,
                'kategori' => $s->kategori,
                'lokasi' => $lokasi,
                'keadaan' => $keadaan->value,
                'keadaan_label' => $keadaan->label(),
            ];
        }

        return $hasil;
    }

    /** @return Collection<int, SesiPresensi> */
    private function sesiAktif(): Collection
    {
        return SesiPresensi::query()
            ->aktif()
            ->with('gedung:id,kode,nama,jenis,poligon,is_active')
            ->urutJam()
            ->get();
    }

    /** @return Collection<int, HariLibur> */
    private function liburDalam(CarbonInterface $dari, CarbonInterface $sampai): Collection
    {
        return HariLibur::query()
            ->whereDate('mulai', '<=', $sampai->format('Y-m-d'))
            ->whereDate('selesai', '>=', $dari->format('Y-m-d'))
            ->get();
    }

    /** @param  Collection<int, HariLibur>  $libur */
    private function liburUntuk(Collection $libur, CarbonInterface $tanggal, ?KategoriPresensi $kategori): ?HariLibur
    {
        return $kategori === null ? null : $libur->first(fn (HariLibur $l) => $l->berlaku($tanggal, $kategori));
    }
}
