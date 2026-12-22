<?php

namespace Database\Seeders;

use App\Enums\KategoriPresensi;
use App\Enums\Kehadiran;
use App\Enums\StatusIzin;
use App\Models\Gedung;
use App\Models\Izin;
use App\Models\SesiPresensi;
use App\Models\User;
use App\Services\Presensi\Geo;
use App\Services\Presensi\JadwalSesi;
use App\Services\Presensi\LayananKoreksi;
use App\Services\Presensi\StatusKehadiran;
use Carbon\CarbonImmutable;
use Database\Seeders\Concerns\DataDemo;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Riwayat presensi CONTOH semua siswa asrama sejak awal bulan lalu sampai saat seed, supaya riwayat,
 * pantau, rekap, dan dasbor punya isi saat demo. BUKAN data latih model (lihat PLAN 4.8 data sintetis).
 *
 *  - Sesi wajib dihitung JadwalSesi: hanya saat menghuni kamar, sesuai jenis kelamin, kecuali hari libur.
 *  - Tiap siswa punya tingkat kedisiplinan sendiri (tepat waktu 70–95%, terlambat 3–12%, sisanya alpa)
 *    supaya urutan rekap bermakna. Titik GPS acak di dalam area sah, jam di dalam jendela sesi.
 *  - Sesi yang beririsan dengan izin/sakit/dispensasi yang berlaku dilewati (siswa tidak di tempat).
 *  - Sesi yang sedang dibuka: sebagian siswa sudah presensi, sisanya masih "belum".
 *  - Tiga alpa dikoreksi lewat LayananKoreksi: dua oleh musyrif (dalam batas H+2), satu oleh pengelola.
 *
 *   php artisan db:seed --class=PresensiDemoSeeder
 *
 * Aman diulang: presensi yang sudah ada (user, sesi, tanggal) dilewati; koreksi ditimpa dengan isi sama.
 */
class PresensiDemoSeeder extends Seeder
{
    use DataDemo;

    public function run(JadwalSesi $jadwal, LayananKoreksi $koreksi): void
    {
        $this->pastikanBukanProduksi();

        mt_srand(2026);
        $sekarang = now();
        $dari = $sekarang->subMonthNoOverflow()->startOfMonth();
        $siswa = User::query()->aktif()->where('kategori', KategoriPresensi::Siswa)->with('izin')->orderBy('id')->get();
        $wajib = $jadwal->untukBanyak($siswa, $dari, $sekarang);
        $baris = [];
        $alpa = [];

        foreach ($siswa as $u) {
            $tepat = mt_rand(70, 95);
            $terlambat = min(100 - $tepat, mt_rand(3, 12));
            $berhalangan = $u->izin->map(fn (Izin $i) => $this->rentangIzin($i, $sekarang))->filter();

            foreach ($wajib[$u->id] as $tanggal => $daftarSesi) {
                $hari = CarbonImmutable::parse($tanggal);

                foreach ($daftarSesi as $sesi) {
                    [$buka, $tutup] = $sesi->jendela($hari);
                    if ($buka->greaterThan($sekarang)
                        || $berhalangan->contains(fn (array $r) => $r[0]->lessThan($tutup) && $r[1]->greaterThan($buka))) {
                        continue;
                    }

                    $isian = $this->presensi($u, $sesi, $hari, $sekarang, mt_rand(1, 100), $tepat, $terlambat);
                    if ($isian !== null) {
                        $baris[] = $isian;
                    } elseif ($tutup->lessThanOrEqualTo($sekarang)) {
                        $alpa[] = [$u, $sesi, $hari];
                    }
                }
            }
        }

        $masuk = 0;
        foreach (array_chunk($baris, 500) as $potongan) {
            $masuk += DB::table('presensi')->insertOrIgnore($potongan);
        }

        $dikoreksi = $this->koreksiContoh($koreksi, $alpa, $sekarang);

        $this->command?->line("  {$masuk} presensi contoh ditambahkan ({$dari->format('j M')} – {$sekarang->format('j M H.i')}), {$dikoreksi} alpa dikoreksi.");
    }

    /**
     * Rentang siswa tidak mengikuti kegiatan karena izin. Izin keluar yang belum kembali dianggap masih
     * berlangsung sampai sekarang (siswa belum di asrama walau sudah lewat rencana kembali).
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}|null
     */
    private function rentangIzin(Izin $izin, CarbonImmutable $sekarang): ?array
    {
        $rentang = StatusKehadiran::rentangDimaafkan($izin);

        if ($rentang !== null && $izin->status === StatusIzin::Keluar) {
            $rentang[1] = $rentang[1]->max($sekarang);
        }

        return $rentang;
    }

    /**
     * Satu baris presensi; null = tidak presensi (alpa, atau sesi masih dibuka dan siswa ini belum datang).
     *
     * @return array<string, mixed>|null
     */
    private function presensi(User $u, SesiPresensi $sesi, CarbonImmutable $tanggal, CarbonImmutable $sekarang, int $nasib, int $tepat, int $terlambat): ?array
    {
        $area = $sesi->gedung->first(fn (Gedung $g) => $g->is_active && $g->punyaArea());
        $poligon = $area?->poligon;
        if ($area === null || $poligon === null || $poligon === [] || $nasib > $tepat + $terlambat) {
            return null;
        }

        [$buka, $tutup] = $sesi->jendela($tanggal);
        $batas = $sesi->batas_tepat_waktu === null
            ? $tutup
            : CarbonImmutable::parse("{$tanggal->format('Y-m-d')} {$sesi->batas_tepat_waktu}", $tanggal->getTimezone())->addMinute();

        // Tepat waktu: antara buka dan batas; terlambat: antara batas dan tutup.
        [$awal, $akhir] = $nasib <= $tepat || $batas->greaterThanOrEqualTo($tutup) ? [$buka, $batas] : [$batas, $tutup];
        $waktu = $awal->addSeconds(mt_rand(0, max(0, $akhir->getTimestamp() - $awal->getTimestamp() - 1)));
        if ($waktu->greaterThan($sekarang)) {
            return null;
        }

        $status = match (true) {
            $sesi->batas_tepat_waktu === null => Kehadiran::Hadir,
            $sesi->tepatWaktu($waktu) => Kehadiran::TepatWaktu,
            default => Kehadiran::Terlambat,
        };
        [$lat, $lng] = $this->titikAcak($poligon);

        return [
            'user_id' => $u->id,
            'sesi_presensi_id' => $sesi->id,
            'gedung_id' => $area->id,
            'tanggal' => $tanggal->format('Y-m-d'),
            'waktu' => $waktu->format('Y-m-d H:i:s'),
            'waktu_perangkat' => $waktu->subSeconds(mt_rand(1, 5))->format('Y-m-d H:i:s'),
            'latitude' => $lat,
            'longitude' => $lng,
            'akurasi' => mt_rand(40, 250) / 10,
            'status' => $status->value,
            'user_agent' => 'Mozilla/5.0 (Linux; Android 14) SiBoard demo',
            'created_at' => $waktu->format('Y-m-d H:i:s'),
            'updated_at' => $waktu->format('Y-m-d H:i:s'),
        ];
    }

    /**
     * Contoh koreksi manual atas alpa: musyrif putra (hadir) & musyrif putri (izin) untuk alpa terbaru
     * dalam H+2, pengelola (sakit) untuk alpa lebih dari dua pekan lalu. Disimpan pada jam koreksinya.
     *
     * @param  list<array{0: User, 1: SesiPresensi, 2: CarbonImmutable}>  $alpa
     */
    private function koreksiContoh(LayananKoreksi $koreksi, array $alpa, CarbonImmutable $sekarang): int
    {
        $terbaru = collect($alpa)->sortByDesc(fn (array $a) => $a[1]->jendela($a[2])[1]->getTimestamp())->values();
        $batasH2 = $sekarang->subDays(LayananKoreksi::batasHari())->startOfDay();
        $rencana = [
            // [petugas, syarat, status, alasan, jeda setelah sesi ditutup]
            [$this->akun(self::MUSYRIF_PUTRA), fn (array $a) => $a[0]->jenis_kelamin === 'L' && $a[2]->greaterThanOrEqualTo($batasH2),
                Kehadiran::Hadir, 'Hadir di masjid, HP tertinggal di kamar (dilihat musyrif).', 30],
            [$this->akun(self::MUSYRIF_PUTRI), fn (array $a) => $a[0]->jenis_kelamin === 'P' && $a[2]->greaterThanOrEqualTo($batasH2),
                Kehadiran::Izin, 'Mengikuti les tambahan di sekolah; surat keterangan menyusul.', 45],
            [$this->akun(self::PENGELOLA), fn (array $a) => $a[2]->lessThan($sekarang->subWeeks(2)),
                Kehadiran::Sakit, 'Sakit di kamar, belum tercatat di menu kesehatan saat itu.', 60 * 24 * 3],
        ];

        $dipakai = [];
        $jumlah = 0;
        foreach ($rencana as [$petugas, $syarat, $status, $alasan, $jedaMenit]) {
            $pilihan = $terbaru->first(fn (array $a) => $syarat($a) && ! in_array($a[0]->id, $dipakai, true));
            if ($pilihan === null) {
                continue;
            }

            [$siswa, $sesi, $tanggal] = $pilihan;
            $dipakai[] = $siswa->id;
            $saatKoreksi = $sesi->jendela($tanggal)[1]->addMinutes($jedaMenit)->min($sekarang);

            $this->pada($saatKoreksi, fn () => $koreksi->simpan($petugas, [
                'user_id' => $siswa->id,
                'sesi_presensi_id' => $sesi->id,
                'tanggal' => $tanggal->format('Y-m-d'),
                'status' => $status->value,
                'alasan' => $alasan,
            ]));
            $jumlah++;
        }

        return $jumlah;
    }

    /**
     * Titik acak di dalam poligon (sampel kotak pembatas, ulangi sampai masuk).
     *
     * @param  non-empty-list<array{0: float, 1: float}>  $poligon
     * @return array{0: float, 1: float}
     */
    private function titikAcak(array $poligon): array
    {
        $lat = array_column($poligon, 0);
        $lng = array_column($poligon, 1);
        $acak = fn (float $min, float $max): float => $min + (mt_rand() / mt_getrandmax()) * ($max - $min);

        for ($i = 0; $i < 100; $i++) {
            $titik = [$acak(min($lat), max($lat)), $acak(min($lng), max($lng))];
            if (Geo::titikDalamPoligon($titik[0], $titik[1], $poligon)) {
                return $titik;
            }
        }

        // Cadangan: titik berat poligon.
        return [array_sum($lat) / count($lat), array_sum($lng) / count($lng)];
    }
}
