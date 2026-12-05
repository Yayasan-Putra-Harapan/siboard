<?php

namespace App\Services\Presensi;

use App\Enums\KategoriPresensi;
use App\Enums\KeadaanSesi;
use App\Enums\Kehadiran;
use App\Models\HariLibur;
use App\Models\SesiPresensi;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

/**
 * Pantau satu sesi pada satu tanggal (PLAN 4.14 d.1): siapa sudah presensi, terlambat, izin, sakit,
 * belum, atau alpa. Musyrif hanya melihat siswa binaannya dan sesi siswa; admin & pengelola melihat
 * semua, termasuk sesi guru/karyawan.
 */
final class PantauPresensi
{
    public function __construct(
        private readonly JadwalSesi $jadwal,
        private readonly StatusKehadiran $status,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function data(User $petugas, ?string $tanggal = null, ?int $sesiId = null): array
    {
        $sekarang = CarbonImmutable::instance(now());
        $hari = $this->tanggal($tanggal, $sekarang);
        $hariIni = $hari->isSameDay($sekarang);
        // Admin & pengelola boleh mengoreksi tanpa batas hari.
        $semua = LayananKoreksi::tanpaBatas($petugas);

        $daftarSesi = $this->jadwal->berlaku($hari)
            ->filter(fn (SesiPresensi $s) => $s->untukKategori(KategoriPresensi::Siswa))
            ->values();
        $sesi = $daftarSesi->firstWhere('id', $sesiId) ?? $this->sesiBawaan($daftarSesi, $hariIni ? $sekarang : null);
        $keadaan = $sesi === null ? null : ($hariIni ? $sesi->keadaan($sekarang) : KeadaanSesi::Ditutup);

        $peserta = $sesi === null ? [] : $this->peserta($petugas, $sesi, $hari, $sekarang);
        $jumlah = array_fill_keys(Kehadiran::values(), 0);
        foreach ($peserta as $p) {
            $jumlah[$p['status']]++;
        }

        $batas = $sekarang->startOfDay()->subDays(LayananKoreksi::batasHari());

        return [
            'tanggal' => $hari->format('Y-m-d'),
            'tanggal_label' => $hari->translatedFormat('l, j F Y'),
            'hari_ini' => $hariIni,
            'libur' => $this->jadwal->libur($hari)->map(fn (HariLibur $l) => [
                'keterangan' => $l->keterangan,
                'kategori' => $l->kategori,
            ])->values()->all(),
            'daftar_sesi' => $daftarSesi->map(fn (SesiPresensi $s) => [
                'id' => $s->id,
                'nama' => $s->nama,
                'jam' => $s->labelJam(),
                'keadaan' => ($hariIni ? $s->keadaan($sekarang) : KeadaanSesi::Ditutup)->value,
            ])->values()->all(),
            'sesi' => $sesi === null || $keadaan === null ? null : [
                'id' => $sesi->id,
                'nama' => $sesi->nama,
                'jam' => $sesi->labelJam(),
                'batas_tepat_waktu' => SesiPresensi::jamPendek($sesi->batas_tepat_waktu),
                'peruntukan' => $sesi->peruntukan,
                'lokasi' => $sesi->gedung->pluck('nama')->all(),
                'keadaan' => $keadaan->value,
                'keadaan_label' => $keadaan->label(),
            ],
            'ringkasan' => ['jumlah' => $jumlah, 'total' => count($peserta)],
            'peserta' => $peserta,
            // Batas koreksi sama untuk semua peserta yang terlihat oleh petugas ini.
            'boleh_koreksi' => $keadaan !== null && $keadaan !== KeadaanSesi::BelumDibuka
                && ($semua || $hari->greaterThanOrEqualTo($batas)),
            'batas_koreksi' => $semua ? null : $batas->format('Y-m-d'),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function peserta(User $petugas, SesiPresensi $sesi, CarbonImmutable $hari, CarbonImmutable $sekarang): array
    {
        /** @var Collection<int, User> $calon */
        $calon = new Collection;
        if ($sesi->untukKategori(KategoriPresensi::Siswa)) {
            $calon = $calon->merge($petugas->siswaTerlihat()
                ->where('is_active', true)
                ->with('penempatanAktif.kamar.gedung')
                ->get());
        }

        $catatan = $this->status->rentangBanyak($calon, $hari, $hari, $sekarang);
        $orang = $calon->keyBy('id');
        $hasil = [];

        foreach ($catatan as $id => $daftar) {
            $u = $orang->get($id);
            if (! $u instanceof User) {
                continue;
            }

            foreach ($daftar as $c) {
                if ($c->sesi->id !== $sesi->id) {
                    continue;
                }
                $kamar = $u->penempatanAktif?->kamar;

                $hasil[] = [
                    'user' => [
                        'id' => $u->id,
                        'name' => $u->name,
                        'nomor_induk' => $u->nomor_induk,
                        'kategori' => $u->kategori?->value,
                        'kamar' => $kamar === null ? null : "{$kamar->gedung->nama} · {$kamar->nama}",
                    ],
                    'status' => $c->status->value,
                    'status_label' => $c->status->label(),
                    'presensi' => $c->presensi === null ? null : [
                        'waktu' => $c->presensi->waktu->toIso8601String(),
                        'status_label' => $c->presensi->status->label(),
                        'gedung' => $c->presensi->gedung?->nama,
                        'akurasi' => $c->presensi->akurasi,
                    ],
                    'izin' => $c->izin === null ? null : [
                        'id' => $c->izin->id,
                        'jenis_label' => $c->izin->jenis->label(),
                        'status_label' => $c->izin->status->label(),
                    ],
                    'menunggu_izin' => $c->menungguIzin,
                    'koreksi' => $c->koreksi === null ? null : [
                        'id' => $c->koreksi->id,
                        'status' => $c->koreksi->status->value,
                        'alasan' => $c->koreksi->alasan,
                        'oleh' => $c->koreksi->pencatat->name,
                        'waktu' => $c->koreksi->updated_at?->toIso8601String(),
                    ],
                ];
            }
        }

        // Yang perlu perhatian di atas (belum, alpa, terlambat); dalam grup urut kamar lalu nama.
        $prioritas = ['belum' => 0, 'alpa' => 1, 'terlambat' => 2];
        usort($hasil, fn (array $a, array $b) => [$prioritas[$a['status']] ?? 3, $a['user']['kamar'] ?? '~', $a['user']['name']]
            <=> [$prioritas[$b['status']] ?? 3, $b['user']['kamar'] ?? '~', $b['user']['name']]);

        return $hasil;
    }

    /**
     * Hari ini: sesi yang sedang dibuka, atau yang terakhir dimulai; tanggal lain: sesi pertama.
     *
     * @param  Collection<int, SesiPresensi>  $sesi
     */
    private function sesiBawaan(Collection $sesi, ?CarbonImmutable $sekarang): ?SesiPresensi
    {
        if ($sekarang === null) {
            return $sesi->first();
        }

        return $sesi->first(fn (SesiPresensi $s) => $s->keadaan($sekarang) === KeadaanSesi::Dibuka)
            ?? $sesi->filter(fn (SesiPresensi $s) => $s->keadaan($sekarang) !== KeadaanSesi::BelumDibuka)->last()
            ?? $sesi->first();
    }

    private function tanggal(?string $nilai, CarbonImmutable $sekarang): CarbonImmutable
    {
        $hari = is_string($nilai) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $nilai) === 1
            ? CarbonImmutable::createFromFormat('!Y-m-d', $nilai, $sekarang->getTimezone())
            : null;

        return $hari instanceof CarbonImmutable && $hari->lessThanOrEqualTo($sekarang) ? $hari : $sekarang->startOfDay();
    }
}
