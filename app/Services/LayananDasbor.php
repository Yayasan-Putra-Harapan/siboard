<?php

namespace App\Services;

use App\Enums\JenisGedung;
use App\Enums\Kehadiran;
use App\Enums\Role;
use App\Enums\StatusIzin;
use App\Enums\StatusKesehatan;
use App\Enums\StatusKunjungan;
use App\Http\Resources\IzinResource;
use App\Http\Resources\PengumumanResource;
use App\Models\CatatanKesehatan;
use App\Models\Izin;
use App\Models\Kamar;
use App\Models\Kunjungan;
use App\Models\Pelanggaran;
use App\Models\Pengumuman;
use App\Models\User;
use App\Services\Asrama\LayananIzin;
use App\Services\Presensi\JadwalSesi;
use App\Services\Presensi\LayananPresensi;
use App\Services\Presensi\StatusKehadiran;

/**
 * Ringkasan beranda sesuai peran: pengumuman untuk semua, statistik untuk petugas, status untuk siswa,
 * jadwal presensi hari ini untuk yang punya kategori presensi, dan semua sesi hari ini untuk pengelola.
 */
final class LayananDasbor
{
    public function __construct(
        private readonly LayananIzin $izin,
        private readonly JadwalSesi $jadwal,
        private readonly LayananPresensi $presensi,
        private readonly StatusKehadiran $kehadiran,
    ) {}

    /** @return array{pengumuman: array<mixed>, petugas: array<string, mixed>|null, siswa: array<string, mixed>|null, presensi: array<string, mixed>} */
    public function untuk(User $pengguna): array
    {
        return [
            'pengumuman' => PengumumanResource::collection(
                Pengumuman::query()
                    ->untuk($pengguna)
                    ->with('penulis:id,name')
                    ->orderByDesc('disematkan')
                    ->orderByDesc('terbit_at')
                    ->limit(5)
                    ->get(),
            )->resolve(),
            'petugas' => $pengguna->role->petugasAsrama() ? $this->ringkasanPetugas($pengguna) : null,
            'siswa' => $pengguna->punyaRole(Role::Siswa) ? $this->ringkasanSiswa($pengguna) : null,
            'presensi' => $this->ringkasanPresensi($pengguna),
        ];
    }

    /**
     * `saya`: kartu sesi wajib pengguna hari ini beserta status kehadirannya (null bila tidak punya
     * kategori presensi, mis. admin).
     * `semua`: seluruh sesi aktif hari ini, khusus admin & pengelola yang mengaturnya.
     *
     * @return array{tanggal: string, saya: list<array<string, mixed>>|null, semua: list<array<string, mixed>>|null}
     */
    private function ringkasanPresensi(User $pengguna): array
    {
        $sekarang = now();

        return [
            'tanggal' => $sekarang->format('Y-m-d'),
            'saya' => $pengguna->kategori === null
                ? null
                : $this->presensi->hariIni($pengguna, $sekarang),
            'semua' => $pengguna->punyaRole(Role::Admin, Role::Pengelola)
                ? $this->jadwal->sajikan($this->jadwal->berlaku($sekarang), $sekarang)
                : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function ringkasanPetugas(User $pengguna): array
    {
        $siswaTerlihat = $pengguna->siswaTerlihat()->select('users.id');

        $kamar = Kamar::query()
            ->where('is_active', true)
            ->whereHas('gedung', fn ($q) => $q
                ->where('jenis', JenisGedung::Asrama)
                ->when($pengguna->punyaRole(Role::Musyrif), fn ($g) => $g->whereIn('id', $pengguna->gedungBinaan()->select('gedung.id'))))
            ->withCount('penghuniAktif')
            ->get();

        $izin = fn () => Izin::query()
            ->whereIn('siswa_id', $siswaTerlihat)
            ->with(['siswa.penempatanAktif.kamar.gedung', 'pengaju:id,name', 'pemroses:id,name']);

        return [
            'hunian' => [
                'kapasitas' => (int) $kamar->sum('kapasitas'),
                'terisi' => (int) $kamar->sum('penghuni_aktif_count'),
                'kamar' => $kamar->count(),
            ],
            'izin' => $this->izin->ringkasan($pengguna),
            'pelanggaran_minggu_ini' => Pelanggaran::query()->whereIn('siswa_id', $siswaTerlihat)
                ->whereDate('tanggal', '>=', now()->startOfWeek())->count(),
            'kesehatan_aktif' => CatatanKesehatan::query()->whereIn('siswa_id', $siswaTerlihat)
                ->where('status', '!=', StatusKesehatan::Sembuh)->count(),
            'kunjungan_hari_ini' => Kunjungan::query()->whereIn('siswa_id', $siswaTerlihat)
                ->whereDate('jadwal', today())
                ->whereIn('status', [StatusKunjungan::Dijadwalkan->value, StatusKunjungan::Berlangsung->value])->count(),
            'izin_menunggu' => IzinResource::collection(
                $izin()->where('status', StatusIzin::Diajukan)->orderBy('mulai')->limit(5)->get()
            )->resolve(),
            'terlambat_kembali' => IzinResource::collection(
                $izin()->where('status', StatusIzin::Keluar)->where('rencana_kembali', '<', now())->orderBy('rencana_kembali')->limit(5)->get()
            )->resolve(),
            'presensi_siswa' => $this->presensiSiswaHariIni($pengguna),
        ];
    }

    /**
     * Rekap tiap sesi siswa hari ini untuk siswa yang terlihat petugas (musyrif: binaannya).
     *
     * @return list<array{id: int, nama: string, jam: string, keadaan: string, keadaan_label: string, jumlah: array<string, int>, total: int}>
     */
    private function presensiSiswaHariIni(User $pengguna): array
    {
        $sekarang = now();
        $siswa = $pengguna->siswaTerlihat()->where('is_active', true)->get();
        $perSesi = [];

        foreach ($this->kehadiran->rentangBanyak($siswa, $sekarang, $sekarang, $sekarang) as $catatan) {
            foreach ($catatan as $c) {
                $s = $c->sesi;
                $perSesi[$s->id] ??= [
                    'id' => $s->id,
                    'nama' => $s->nama,
                    'jam' => $s->labelJam(),
                    'mulai' => $s->jam_mulai,
                    'keadaan' => $s->keadaan($sekarang)->value,
                    'keadaan_label' => $s->keadaan($sekarang)->label(),
                    'jumlah' => array_fill_keys(Kehadiran::values(), 0),
                    'total' => 0,
                ];
                $perSesi[$s->id]['jumlah'][$c->status->value]++;
                $perSesi[$s->id]['total']++;
            }
        }

        usort($perSesi, fn (array $a, array $b) => [$a['mulai'], $a['nama']] <=> [$b['mulai'], $b['nama']]);

        return array_map(function (array $x) {
            unset($x['mulai']);

            return $x;
        }, $perSesi);
    }

    /**
     * @return array<string, mixed>
     */
    private function ringkasanSiswa(User $siswa): array
    {
        $siswa->load('penempatanAktif.kamar.gedung');
        $izin = $siswa->izin()
            ->with('siswa')
            ->whereIn('status', [StatusIzin::Diajukan->value, ...StatusIzin::nilaiAktif()])
            ->latest('mulai')
            ->first();

        $penempatan = $siswa->penempatanAktif;

        return [
            'id' => $siswa->id,
            'kamar' => $penempatan === null ? null : "{$penempatan->kamar->gedung->nama} · {$penempatan->kamar->nama}",
            'total_poin' => (int) $siswa->pelanggaran()->sum('poin'),
            'izin_berjalan' => $izin === null ? null : (new IzinResource($izin))->resolve(),
        ];
    }
}
