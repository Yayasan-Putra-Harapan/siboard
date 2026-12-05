<?php

namespace App\Services\Presensi;

use App\Enums\JenisIzin;
use App\Enums\KategoriPresensi;
use App\Enums\Kehadiran;
use App\Enums\StatusIzin;
use App\Models\Izin;
use App\Models\KoreksiKehadiran;
use App\Models\Presensi;
use App\Models\SesiPresensi;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;

/**
 * Satu-satunya tempat aturan status kehadiran (PLAN 4.14 b). Status dihitung, tidak disimpan,
 * jadi izin yang disetujui belakangan langsung mengubah "alpa" menjadi "sakit"/"izin".
 *
 * Urutan untuk setiap sesi wajib (sesi tidak wajib & hari libur sudah disaring JadwalSesi):
 *   1. ada koreksi petugas         → status koreksi (penanda manual)
 *   2. ada presensi GPS            → tepat_waktu / terlambat / hadir
 *   3. ada izin yang menutupi sesi → sakit (izin sakit) / izin (keluar, pulang)
 *   4. jendela sesi belum tutup    → belum (tandai bila ada pengajuan izin menunggu)
 *   5. selain itu                  → alpa
 *
 * "Menutupi" = rentang izin beririsan dengan jendela [buka, tutup) sesi:
 *   - izin sakit/dispensasi: mulai s.d. kembali_at (sudah sembuh) atau rencana_kembali;
 *   - izin keluar / pulang : keluar_at s.d. yang LEBIH AWAL antara kembali_at dan rencana_kembali.
 *     Disetujui tapi belum keluar tidak memaafkan; terlambat kembali tidak dimaafkan.
 * Hanya izin disetujui / keluar / kembali yang memaafkan.
 */
final class StatusKehadiran
{
    private const IZIN_BERLAKU = [StatusIzin::Disetujui, StatusIzin::Keluar, StatusIzin::Kembali];

    public function __construct(private readonly JadwalSesi $jadwal) {}

    /**
     * Status setiap sesi wajib pengguna dalam rentang tanggal, urut tanggal lalu jam.
     *
     * @return list<CatatanKehadiran>
     */
    public function rentang(User $pengguna, CarbonInterface $dari, CarbonInterface $sampai, ?CarbonInterface $sekarang = null): array
    {
        return $this->rentangBanyak([$pengguna], $dari, $sampai, $sekarang)[$pengguna->id];
    }

    /**
     * Status banyak pengguna sekaligus (pantau & rekap). Presensi, izin, dan koreksi dimuat sekali.
     *
     * @param  iterable<User>  $pengguna
     * @return array<int, list<CatatanKehadiran>> [user_id => catatan urut tanggal lalu jam]
     */
    public function rentangBanyak(iterable $pengguna, CarbonInterface $dari, CarbonInterface $sampai, ?CarbonInterface $sekarang = null): array
    {
        $sekarang ??= now();
        $jadwal = $this->jadwal->untukBanyak($pengguna, $dari, $sampai);

        $id = [];
        $idSiswa = [];
        $hasil = [];
        foreach ($pengguna as $u) {
            $hasil[$u->id] = [];
            foreach ($jadwal[$u->id] as $sesi) {
                if ($sesi->isNotEmpty()) {
                    $id[] = $u->id;
                    if ($u->kategori === KategoriPresensi::Siswa) {
                        $idSiswa[] = $u->id;
                    }
                    break;
                }
            }
        }
        if ($id === []) {
            return $hasil;
        }

        $awal = CarbonImmutable::instance($dari)->startOfDay();
        $akhir = CarbonImmutable::instance($sampai)->startOfDay()->addDay();
        $rentangTanggal = [$awal->format('Y-m-d'), $sampai->format('Y-m-d')];
        $kunci = fn (int $user, CarbonInterface $tanggal, int $sesi) => "{$user}|{$tanggal->format('Y-m-d')}|{$sesi}";

        $presensi = Presensi::query()
            ->with('gedung:id,nama')
            ->whereIn('user_id', $id)
            ->whereBetween('tanggal', $rentangTanggal)
            ->get()
            ->keyBy(fn (Presensi $p) => $kunci($p->user_id, $p->tanggal, $p->sesi_presensi_id));

        $koreksi = KoreksiKehadiran::query()
            ->with('pencatat:id,name')
            ->whereIn('user_id', $id)
            ->whereBetween('tanggal', $rentangTanggal)
            ->get()
            ->keyBy(fn (KoreksiKehadiran $k) => $kunci($k->user_id, $k->tanggal, $k->sesi_presensi_id));

        $izin = $idSiswa === [] ? collect() : Izin::query()
            ->whereIn('siswa_id', $idSiswa)
            ->whereIn('status', [StatusIzin::Diajukan->value, ...array_map(fn (StatusIzin $s) => $s->value, self::IZIN_BERLAKU)])
            ->where('mulai', '<', $akhir)
            ->where(fn ($q) => $q->where('rencana_kembali', '>', $awal)->orWhere('kembali_at', '>', $awal))
            ->orderBy('mulai')
            ->get()
            ->groupBy('siswa_id');

        foreach ($id as $u) {
            /** @var Collection<int, Izin> $izinSiswa */
            $izinSiswa = $izin->get($u, new Collection);

            foreach ($jadwal[$u] as $tanggal => $daftarSesi) {
                $hari = CarbonImmutable::parse($tanggal, $sekarang->getTimezone());

                foreach ($daftarSesi as $sesi) {
                    $hasil[$u][] = $this->satu($u, $tanggal, $hari, $sesi, $sekarang, $koreksi->get($kunci($u, $hari, $sesi->id)),
                        $presensi->get($kunci($u, $hari, $sesi->id)), $izinSiswa);
                }
            }
        }

        return $hasil;
    }

    /** @param  Collection<int, Izin>  $izin */
    private function satu(int $user, string $tanggal, CarbonImmutable $hari, SesiPresensi $sesi, CarbonInterface $sekarang,
        ?KoreksiKehadiran $koreksi, ?Presensi $presensi, Collection $izin): CatatanKehadiran
    {
        if ($koreksi !== null) {
            return new CatatanKehadiran($tanggal, $sesi, $koreksi->status, presensi: $presensi, koreksi: $koreksi, userId: $user);
        }

        if ($presensi !== null) {
            return new CatatanKehadiran($tanggal, $sesi, $presensi->status, presensi: $presensi, userId: $user);
        }

        [$buka, $tutup] = $sesi->jendela($hari);

        $memaafkan = $izin->first(fn (Izin $i) => $this->beririsan(self::rentangDimaafkan($i), $buka, $tutup));
        if ($memaafkan !== null) {
            $status = $memaafkan->jenis === JenisIzin::Sakit ? Kehadiran::Sakit : Kehadiran::Izin;

            return new CatatanKehadiran($tanggal, $sesi, $status, izin: $memaafkan, userId: $user);
        }

        $menunggu = $izin->first(fn (Izin $i) => $i->status === StatusIzin::Diajukan
            && $this->beririsan([$i->mulai, $i->rencana_kembali], $buka, $tutup));

        return new CatatanKehadiran(
            $tanggal,
            $sesi,
            $sekarang->lessThan($tutup) ? Kehadiran::Belum : Kehadiran::Alpa,
            izin: $menunggu,
            menungguIzin: $menunggu !== null,
            userId: $user,
        );
    }

    /**
     * Rentang waktu yang dimaafkan sebuah izin; null bila izin itu (belum) memaafkan apa pun.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}|null
     */
    public static function rentangDimaafkan(Izin $izin): ?array
    {
        if (! in_array($izin->status, self::IZIN_BERLAKU, true)) {
            return null;
        }

        if ($izin->jenis->tanpaKeluar()) {
            return [$izin->mulai, $izin->kembali_at ?? $izin->rencana_kembali];
        }

        if ($izin->keluar_at === null) {
            return null;
        }

        $selesai = $izin->kembali_at !== null && $izin->kembali_at->lessThan($izin->rencana_kembali)
            ? $izin->kembali_at
            : $izin->rencana_kembali;

        return [$izin->keluar_at, $selesai];
    }

    /**
     * Jumlah per status + persentase kehadiran. Rumus usulan (PLAN 4.14 b):
     * hadir ÷ (wajib − izin − sakit) × 100, dengan "wajib" tidak menghitung sesi yang belum lewat.
     *
     * @param  list<CatatanKehadiran>  $catatan
     * @return array{jumlah: array<string, int>, wajib: int, hadir: int, persen: float|null}
     */
    public static function ringkas(array $catatan): array
    {
        $jumlah = array_fill_keys(Kehadiran::values(), 0);
        foreach ($catatan as $c) {
            $jumlah[$c->status->value]++;
        }

        $wajib = count($catatan) - $jumlah[Kehadiran::Belum->value];
        $hadir = $jumlah[Kehadiran::TepatWaktu->value] + $jumlah[Kehadiran::Terlambat->value] + $jumlah[Kehadiran::Hadir->value];
        $penyebut = $wajib - $jumlah[Kehadiran::Izin->value] - $jumlah[Kehadiran::Sakit->value];

        return [
            'jumlah' => $jumlah,
            'wajib' => $wajib,
            'hadir' => $hadir,
            'persen' => $penyebut > 0 ? round($hadir / $penyebut * 100, 1) : null,
        ];
    }

    /**
     * @param  array{0: CarbonInterface, 1: CarbonInterface}|null  $rentang
     */
    private function beririsan(?array $rentang, CarbonInterface $buka, CarbonInterface $tutup): bool
    {
        return $rentang !== null && $rentang[0]->lessThan($tutup) && $rentang[1]->greaterThan($buka);
    }
}
