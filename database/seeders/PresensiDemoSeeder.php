<?php

namespace Database\Seeders;

use App\Enums\Kehadiran;
use App\Models\Gedung;
use App\Models\Izin;
use App\Models\SesiPresensi;
use App\Models\User;
use App\Services\Presensi\Geo;
use App\Services\Presensi\JadwalSesi;
use App\Services\Presensi\StatusKehadiran;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Riwayat presensi CONTOH sejak awal bulan lalu sampai kemarin untuk semua siswa asrama,
 * supaya halaman riwayat & dasbor punya isi saat demo: ±80% tepat waktu, ±10% terlambat, sisanya
 * alpa. Titik GPS acak di dalam area sah. BUKAN data latih model (lihat PLAN 4.8 data sintetis).
 *
 *   php artisan db:seed --class=PresensiDemoSeeder
 *
 * Aman diulang: presensi yang sudah ada (user, sesi, tanggal) dilewati.
 */
class PresensiDemoSeeder extends Seeder
{
    public function run(JadwalSesi $jadwal): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('PresensiDemoSeeder berisi data contoh dan tidak boleh dijalankan di produksi.');
        }

        mt_srand(2026);
        $sampai = now()->subDay()->startOfDay();
        $dari = now()->subMonthNoOverflow()->startOfMonth()->startOfDay();
        $baris = [];

        $pengguna = User::query()->where('is_active', true)->whereNotNull('kategori')->with('izin')->orderBy('id')->get();
        foreach ($pengguna as $u) {
            // Rentang izin/sakit demo: siswa yang sedang izin tidak presensi.
            $berhalangan = $u->izin->map(fn (Izin $i) => StatusKehadiran::rentangDimaafkan($i))->filter();

            foreach ($jadwal->untukRentang($u, $dari, $sampai) as $tanggal => $daftarSesi) {
                foreach ($daftarSesi as $sesi) {
                    [$buka, $tutup] = $sesi->jendela(CarbonImmutable::parse($tanggal));
                    if ($berhalangan->contains(fn (array $r) => $r[0]->lessThan($tutup) && $r[1]->greaterThan($buka))) {
                        continue;
                    }

                    $isian = $this->presensi($u, $sesi, CarbonImmutable::parse($tanggal));
                    if ($isian !== null) {
                        $baris[] = $isian;
                    }
                }
            }
        }

        $masuk = 0;
        foreach (array_chunk($baris, 500) as $potongan) {
            $masuk += DB::table('presensi')->insertOrIgnore($potongan);
        }

        $this->command?->line("  {$masuk} presensi contoh ditambahkan ({$dari->format('j M')} – {$sampai->format('j M')}).");
    }

    /** @return array<string, mixed>|null null = alpa */
    private function presensi(User $u, SesiPresensi $sesi, CarbonImmutable $tanggal): ?array
    {
        $area = $sesi->gedung->first(fn (Gedung $g) => $g->is_active && $g->punyaArea());
        $poligon = $area?->poligon;
        $nasib = mt_rand(1, 100);
        if ($area === null || $poligon === null || $poligon === [] || $nasib > 90) {
            return null;
        }

        [$buka, $tutup] = $sesi->jendela($tanggal);
        $batas = $sesi->batas_tepat_waktu === null
            ? $tutup
            : CarbonImmutable::parse("{$tanggal->format('Y-m-d')} {$sesi->batas_tepat_waktu}", $tanggal->getTimezone())->addMinute();

        // ≤ 80: sebelum batas; 81–90: terlambat (setelah batas, sebelum tutup).
        [$awal, $akhir] = $nasib <= 80 || $batas->greaterThanOrEqualTo($tutup) ? [$buka, $batas] : [$batas, $tutup];
        $waktu = $awal->addSeconds(mt_rand(0, max(0, $akhir->getTimestamp() - $awal->getTimestamp() - 1)));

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
     * Titik acak di dalam poligon (sampel kotak pembatas, ulangi sampai masuk).
     *
     * @param  non-empty-list<array{0: float, 1: float}>  $poligon
     * @return array{0: float, 1: float}
     */
    private function titikAcak(array $poligon): array
    {
        $lat = array_column($poligon, 0);
        $lng = array_column($poligon, 1);
        [$latMin, $latMaks, $lngMin, $lngMaks] = [$poligon[0][0], $poligon[0][0], $poligon[0][1], $poligon[0][1]];
        foreach ($poligon as [$la, $ln]) {
            [$latMin, $latMaks] = [min($latMin, $la), max($latMaks, $la)];
            [$lngMin, $lngMaks] = [min($lngMin, $ln), max($lngMaks, $ln)];
        }
        $acak = fn (float $min, float $max) => $min + (mt_rand() / mt_getrandmax()) * ($max - $min);

        for ($i = 0; $i < 100; $i++) {
            $titik = [$acak($latMin, $latMaks), $acak($lngMin, $lngMaks)];
            if (Geo::titikDalamPoligon($titik[0], $titik[1], $poligon)) {
                return $titik;
            }
        }

        // Cadangan: titik berat poligon.
        return [array_sum($lat) / count($lat), array_sum($lng) / count($lng)];
    }
}
