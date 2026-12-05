<?php

namespace App\Services\Presensi;

use App\Enums\KategoriPresensi;
use App\Enums\KeadaanSesi;
use App\Enums\Kehadiran;
use App\Exceptions\AksiDitolak;
use App\Models\Gedung;
use App\Models\Presensi;
use App\Models\SesiPresensi;
use App\Models\User;
use App\Support\Hasil;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;

/**
 * Presensi mandiri (siswa, guru, karyawan): mencatat presensi GPS, kartu sesi hari ini, dan riwayat.
 * Semua keputusan memakai jam SERVER; posisi di peta browser hanya untuk tampilan.
 */
final class LayananPresensi
{
    public function __construct(
        private readonly JadwalSesi $jadwal,
        private readonly StatusKehadiran $status,
    ) {}

    /**
     * Catat presensi GPS. Urutan pemeriksaan mengikuti PLAN 4.3; yang gagal tidak disimpan.
     *
     * @param  array<string, mixed>  $data  hasil PresensiRequest
     * @return Hasil<Presensi>
     *
     * @throws AksiDitolak
     */
    public function catat(User $pengguna, array $data, ?string $userAgent = null): Hasil
    {
        $sekarang = now();
        $sesi = SesiPresensi::query()->with('gedung')->findOrFail((int) $data['sesi_presensi_id']);
        $lat = (float) $data['latitude'];
        $lng = (float) $data['longitude'];
        $akurasi = isset($data['akurasi']) && is_numeric($data['akurasi']) ? (float) $data['akurasi'] : null;

        // 2–3. Sesi untuk orang ini, hari ini.
        if (! $sesi->is_active || ! $sesi->untukKategori($pengguna->kategori)) {
            throw AksiDitolak::terlarang("Sesi {$sesi->nama} bukan untuk Anda.");
        }
        if (! $sesi->berlakuPada($sekarang)) {
            throw new AksiDitolak("Tidak ada sesi {$sesi->nama} hari ini ({$sesi->labelHari()}).", 422);
        }
        $libur = $this->jadwal->liburPengguna($pengguna, $sekarang);
        if ($libur !== null) {
            throw new AksiDitolak("Hari ini libur presensi ({$libur}).", 422);
        }
        if (! $this->jadwal->untuk($pengguna, $sekarang)->contains('id', $sesi->id)) {
            throw AksiDitolak::terlarang($this->alasanTidakWajib($pengguna, $sesi));
        }

        // 4. Jendela waktu (jam server).
        $keadaan = $sesi->keadaan($sekarang);
        if ($keadaan !== KeadaanSesi::Dibuka) {
            throw new AksiDitolak(
                "Presensi {$sesi->nama} hanya dibuka pukul {$sesi->labelJam()}."
                .($keadaan === KeadaanSesi::Ditutup ? ' Sesi hari ini sudah ditutup.' : ''),
                422,
            );
        }

        // 5. Belum presensi sesi ini hari ini (dijaga juga oleh UNIQUE index).
        $ada = Presensi::query()
            ->where('user_id', $pengguna->id)
            ->where('sesi_presensi_id', $sesi->id)
            ->whereDate('tanggal', $sekarang->format('Y-m-d'))
            ->first();
        if ($ada !== null) {
            throw new AksiDitolak("Anda sudah presensi {$sesi->nama} hari ini pukul {$ada->waktu->format('H.i')}.", 409);
        }

        // 6. Akurasi GPS (opsional, config presensi.akurasi_maks_meter).
        $maks = config('presensi.akurasi_maks_meter');
        if (is_numeric($maks) && $akurasi !== null && $akurasi > (float) $maks) {
            throw new AksiDitolak(
                'Akurasi GPS ±'.(int) round($akurasi).' m terlalu rendah (maksimal ±'.(int) $maks.' m). Pindah ke area terbuka lalu coba lagi.',
                422,
            );
        }

        // 7. Di dalam salah satu area sah (ray casting).
        $area = $this->areaSah($sesi);
        if ($area === []) {
            throw new AksiDitolak("Area presensi untuk sesi {$sesi->nama} belum diatur. Hubungi admin asrama.", 409);
        }
        $gedung = $this->gedungYangMemuat($area, $lat, $lng);
        if ($gedung === null) {
            throw new AksiDitolak($this->pesanDiLuarArea($area, $lat, $lng), 422);
        }

        // 8. Simpan dengan status dari jam server.
        $status = match (true) {
            $sesi->batas_tepat_waktu === null => Kehadiran::Hadir,
            $sesi->tepatWaktu($sekarang) => Kehadiran::TepatWaktu,
            default => Kehadiran::Terlambat,
        };

        try {
            $presensi = Presensi::query()->create([
                'user_id' => $pengguna->id,
                'sesi_presensi_id' => $sesi->id,
                'gedung_id' => $gedung->id,
                'tanggal' => $sekarang->format('Y-m-d'),
                'waktu' => $sekarang,
                'waktu_perangkat' => $this->waktuPerangkat($data['waktu_perangkat'] ?? null, $sekarang),
                'latitude' => $lat,
                'longitude' => $lng,
                'akurasi' => $akurasi,
                'status' => $status,
                'user_agent' => $userAgent === null ? null : Str::limit($userAgent, 497),
            ]);
        } catch (UniqueConstraintViolationException) {
            // Dua permintaan bersamaan (double-tap) yang sama-sama lolos cek 5.
            throw new AksiDitolak("Anda sudah presensi {$sesi->nama} hari ini.", 409);
        }

        return new Hasil(
            "Presensi {$sesi->nama} tercatat pukul {$presensi->waktu->format('H.i')} · {$status->label()}.",
            $presensi->setRelation('sesi', $sesi)->setRelation('gedung', $gedung),
        );
    }

    /**
     * Kartu setiap sesi wajib hari ini beserta statusnya (halaman presensi, dasbor, API).
     *
     * @return list<array<string, mixed>>
     */
    public function hariIni(User $pengguna, ?CarbonInterface $sekarang = null): array
    {
        $sekarang ??= now();
        $siswa = $pengguna->kategori === KategoriPresensi::Siswa;
        $kartu = [];

        foreach ($this->status->rentang($pengguna, $sekarang, $sekarang, $sekarang) as $c) {
            $s = $c->sesi;
            $keadaan = $s->keadaan($sekarang);
            $area = $this->areaSah($s);
            $p = $c->presensi;

            $lokasi = [];
            foreach ($s->gedung as $g) {
                $lokasi[] = $g->nama;
            }

            $kartu[] = [
                'id' => $s->id,
                'nama' => $s->nama,
                'keterangan' => $s->keterangan,
                'jam_mulai' => SesiPresensi::jamPendek($s->jam_mulai),
                'jam_selesai' => SesiPresensi::jamPendek($s->jam_selesai),
                'batas_tepat_waktu' => SesiPresensi::jamPendek($s->batas_tepat_waktu),
                'peruntukan' => $s->peruntukan,
                'lokasi' => $lokasi,
                'area' => array_map(fn (Gedung $g) => ['id' => $g->id, 'nama' => $g->nama, 'poligon' => $g->poligon], $area),
                'keadaan' => $keadaan->value,
                'keadaan_label' => $keadaan->label(),
                'status' => $c->status->value,
                'status_label' => $c->status->label(),
                'presensi' => $p === null ? null : [
                    'id' => $p->id,
                    'waktu' => $p->waktu->toIso8601String(),
                    'status' => $p->status->value,
                    'status_label' => $p->status->label(),
                    'gedung' => $p->gedung?->nama,
                    'akurasi' => $p->akurasi,
                ],
                'izin' => $c->izin === null ? null : [
                    'id' => $c->izin->id,
                    'jenis' => $c->izin->jenis->value,
                    'jenis_label' => $c->izin->jenis->label(),
                    'status' => $c->izin->status->value,
                    'status_label' => $c->izin->status->label(),
                ],
                'menunggu_izin' => $c->menungguIzin,
                // Siswa yang sakit/izin tapi ternyata hadir tetap boleh presensi.
                'bisa_presensi' => $keadaan === KeadaanSesi::Dibuka && $p === null && $area !== [],
                'bisa_izin' => $siswa && $p === null && $c->izin === null && $keadaan !== KeadaanSesi::Ditutup,
            ];
        }

        return $kartu;
    }

    /**
     * Riwayat satu bulan ('Y-m'; bawaan bulan ini), dari tanggal 1 sampai hari ini.
     *
     * @return array{bulan: string, label: string, sebelumnya: string|null, berikutnya: string|null, hari: list<array<string, mixed>>, ringkasan: array<string, mixed>}
     */
    public function riwayat(User $pengguna, ?string $bulan = null, ?CarbonInterface $sekarang = null): array
    {
        $sekarang = CarbonImmutable::instance($sekarang ?? now());
        $bulanIni = $sekarang->startOfMonth()->startOfDay();
        $terjauh = $bulanIni->subMonths(max(0, (int) config('presensi.riwayat_maks_bulan', 12) - 1));

        $awal = is_string($bulan) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $bulan) === 1
            ? CarbonImmutable::createFromFormat('!Y-m', $bulan, $sekarang->getTimezone())
            : $bulanIni;
        if (! $awal instanceof CarbonImmutable || $awal->greaterThan($bulanIni)) {
            $awal = $bulanIni;
        }
        if ($awal->lessThan($terjauh)) {
            $awal = $terjauh;
        }
        $akhir = $awal->endOfMonth()->lessThan($sekarang) ? $awal->endOfMonth() : $sekarang;

        $catatan = $this->status->rentang($pengguna, $awal, $akhir, $sekarang);

        /** @var array<string, list<array<string, mixed>>> $perTanggal */
        $perTanggal = [];
        foreach ($catatan as $c) {
            $perTanggal[$c->tanggal][] = [
                'sesi_id' => $c->sesi->id,
                'nama' => $c->sesi->nama,
                'jam' => $c->sesi->labelJam(),
                'status' => $c->status->value,
                'status_label' => $c->status->label(),
                'waktu' => $c->presensi?->waktu->toIso8601String(),
                'izin' => $c->izin?->jenis->label(),
                'menunggu_izin' => $c->menungguIzin,
            ];
        }
        krsort($perTanggal);

        $hari = [];
        foreach ($perTanggal as $tanggal => $sesi) {
            $hari[] = [
                'tanggal' => $tanggal,
                'label' => CarbonImmutable::parse($tanggal)->translatedFormat('l, j F'),
                'sesi' => $sesi,
            ];
        }

        $sebelumnya = $awal->subMonth();
        $berikutnya = $awal->addMonth();

        return [
            'bulan' => $awal->format('Y-m'),
            'label' => $awal->translatedFormat('F Y'),
            'sebelumnya' => $sebelumnya->greaterThanOrEqualTo($terjauh) ? $sebelumnya->format('Y-m') : null,
            'berikutnya' => $berikutnya->lessThanOrEqualTo($bulanIni) ? $berikutnya->format('Y-m') : null,
            'hari' => $hari,
            'ringkasan' => StatusKehadiran::ringkas($catatan),
        ];
    }

    /**
     * Gedung aktif berpoligon yang sah untuk sesi itu.
     *
     * @return list<Gedung>
     */
    private function areaSah(SesiPresensi $sesi): array
    {
        $hasil = [];
        foreach ($sesi->gedung as $g) {
            if ($g->is_active && $g->punyaArea()) {
                $hasil[] = $g;
            }
        }

        return $hasil;
    }

    /** @param  list<Gedung>  $area */
    private function gedungYangMemuat(array $area, float $lat, float $lng): ?Gedung
    {
        foreach ($area as $g) {
            if (Geo::titikDalamPoligon($lat, $lng, $g->poligon ?? [])) {
                return $g;
            }
        }

        return null;
    }

    /** @param  list<Gedung>  $area */
    private function pesanDiLuarArea(array $area, float $lat, float $lng): string
    {
        $terdekat = null;
        $jarak = INF;
        foreach ($area as $g) {
            $j = Geo::jarakKePoligon($lat, $lng, $g->poligon ?? []);
            if ($j < $jarak) {
                [$terdekat, $jarak] = [$g, $j];
            }
        }

        $nama = implode(' / ', array_map(fn (Gedung $g) => $g->nama, $area));
        $perkiraan = $terdekat !== null && is_finite($jarak)
            ? " Posisi Anda sekitar {$this->bulatkanJarak($jarak)} dari batas {$terdekat->nama}."
            : '';

        return "Anda berada di luar area presensi ({$nama}).{$perkiraan} Pastikan GPS aktif dan Anda sudah berada di lokasi.";
    }

    private function bulatkanJarak(float $meter): string
    {
        return $meter >= 1000 ? number_format($meter / 1000, 1, ',', '.').' km' : max(1, (int) round($meter)).' m';
    }

    private function alasanTidakWajib(User $pengguna, SesiPresensi $sesi): string
    {
        if ($pengguna->kategori === KategoriPresensi::Siswa && ! $pengguna->penempatanAktif()->exists()) {
            return 'Anda belum ditempatkan di kamar asrama, jadi belum wajib presensi. Hubungi pengelola asrama.';
        }

        return match ($sesi->peruntukan) {
            'L' => "Sesi {$sesi->nama} khusus siswa putra.",
            'P' => "Sesi {$sesi->nama} khusus siswa putri.",
            default => "Anda tidak wajib mengikuti sesi {$sesi->nama} hari ini.",
        };
    }

    private function waktuPerangkat(mixed $nilai, CarbonInterface $sekarang): ?CarbonImmutable
    {
        if (! is_string($nilai) || $nilai === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($nilai)->setTimezone($sekarang->getTimezone());
        } catch (\Throwable) {
            return null;
        }
    }
}
