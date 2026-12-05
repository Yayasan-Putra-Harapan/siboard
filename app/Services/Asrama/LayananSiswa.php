<?php

namespace App\Services\Asrama;

use App\Enums\Role;
use App\Enums\StatusIzin;
use App\Enums\StatusKesehatan;
use App\Http\Resources\CatatanKesehatanResource;
use App\Http\Resources\IzinResource;
use App\Http\Resources\KunjunganResource;
use App\Http\Resources\PelanggaranResource;
use App\Http\Resources\PenghuniKamarResource;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Monitoring siswa asrama: daftar siswa binaan + profil 360° per siswa.
 */
final class LayananSiswa
{
    public const KONDISI = ['semua', 'belum-kamar', 'sedang-keluar', 'sakit'];

    /**
     * @param  array{q?: string, gedung_id?: int, kondisi?: string}  $filter
     * @return LengthAwarePaginator<int, User>
     */
    public function daftar(User $pengguna, array $filter, int $perHalaman = 20): LengthAwarePaginator
    {
        $q = trim($filter['q'] ?? '');
        $gedungId = $filter['gedung_id'] ?? 0;
        $kondisi = $filter['kondisi'] ?? '';

        return $pengguna->siswaTerlihat()
            ->with('penempatanAktif.kamar.gedung')
            ->withSum('pelanggaran', 'poin')
            ->withExists(['izin as sedang_keluar' => fn ($b) => $b->where('status', StatusIzin::Keluar)])
            ->withExists(['catatanKesehatan as sedang_sakit' => fn ($b) => $b->where('status', '!=', StatusKesehatan::Sembuh)])
            ->when($q !== '', fn ($b) => $b->where(fn ($w) => $w
                ->where('name', 'like', "%{$q}%")
                ->orWhere('nomor_induk', 'like', "%{$q}%")))
            ->when($gedungId > 0, fn ($b) => $b->whereHas('penempatanAktif.kamar', fn ($k) => $k->where('gedung_id', $gedungId)))
            ->when($kondisi === 'belum-kamar', fn ($b) => $b->whereDoesntHave('penempatanAktif'))
            ->when($kondisi === 'sedang-keluar', fn ($b) => $b->whereHas('izin', fn ($i) => $i->where('status', StatusIzin::Keluar)))
            ->when($kondisi === 'sakit', fn ($b) => $b->whereHas('catatanKesehatan', fn ($c) => $c->where('status', '!=', StatusKesehatan::Sembuh)))
            ->orderBy('name')
            ->paginate(min(100, max(1, $perHalaman)))
            ->withQueryString();
    }

    /** 404 bila bukan siswa, 403 bila di luar binaan pengguna. */
    public function pastikanBolehDilihat(User $pengguna, User $siswa): void
    {
        abort_unless($siswa->role === Role::Siswa, 404);
        $pengguna->pastikanBolehMelihatSiswa($siswa);
    }

    /**
     * Profil 360°: kamar, ringkasan, izin, pelanggaran, kesehatan, kunjungan.
     * Siswa sendiri bisa membuka profilnya.
     *
     * @return array<string, mixed>
     */
    public function profil(User $pengguna, User $siswa): array
    {
        $this->pastikanBolehDilihat($pengguna, $siswa);

        $siswa->load(['penempatan' => fn ($q) => $q->with('kamar.gedung')->orderByDesc('tanggal_masuk')]);
        $aktif = $siswa->penempatan->firstWhere('tanggal_keluar', null);

        return [
            'siswa' => [
                'id' => $siswa->id,
                'name' => $siswa->name,
                'nomor_induk' => $siswa->nomor_induk,
                'jenis_kelamin' => $siswa->jenis_kelamin,
                'is_active' => $siswa->is_active,
                'status_master_label' => $siswa->status_master?->label(),
            ],
            'kamar' => $aktif === null ? null : [
                'id' => $aktif->kamar->id,
                'gedung' => $aktif->kamar->gedung->nama,
                'nama' => $aktif->kamar->nama,
                'no_kasur' => $aktif->no_kasur,
                'sejak' => $aktif->tanggal_masuk->format('Y-m-d'),
            ],
            'riwayat_kamar' => PenghuniKamarResource::collection($siswa->penempatan)->resolve(),
            'ringkasan' => [
                'total_poin' => (int) $siswa->pelanggaran()->sum('poin'),
                'jumlah_pelanggaran' => $siswa->pelanggaran()->count(),
                'izin_bulan_ini' => $siswa->izin()->where('mulai', '>=', now()->startOfMonth())
                    ->whereNotIn('status', [StatusIzin::Ditolak->value, StatusIzin::Dibatalkan->value])->count(),
                'kunjungan' => $siswa->kunjungan()->count(),
            ],
            'izin' => IzinResource::collection(
                $siswa->izin()->with('siswa')->orderByDesc('mulai')->limit(10)->get()
            )->resolve(),
            'pelanggaran' => PelanggaranResource::collection(
                $siswa->pelanggaran()->with('kategori')->orderByDesc('tanggal')->limit(20)->get()
            )->resolve(),
            'kesehatan' => CatatanKesehatanResource::collection(
                $siswa->catatanKesehatan()->orderByDesc('tanggal')->limit(10)->get()
            )->resolve(),
            'kunjungan' => KunjunganResource::collection(
                $siswa->kunjungan()->orderByDesc('jadwal')->limit(10)->get()
            )->resolve(),
            'dilihat_siswa_sendiri' => $pengguna->is($siswa),
        ];
    }
}
