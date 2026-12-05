<?php

namespace App\Services\Master;

use App\Enums\Role;
use App\Exceptions\AksiDitolak;
use App\Models\User;
use App\Support\Hasil;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;

/**
 * Master Pengguna. Akun siswa/guru/karyawan berasal dari Master Data; untuk akun itu SiBoard hanya
 * mengatur peran & kategori. Akun lokal (admin TI, petugas di luar Master Data) dikelola penuh.
 */
final class LayananPengguna
{
    /**
     * @param  array{q?: string, role?: string, status?: string, sumber?: string}  $filter
     * @return LengthAwarePaginator<int, User>
     */
    public function daftar(array $filter, int $perHalaman = 15): LengthAwarePaginator
    {
        $q = trim($filter['q'] ?? '');
        $role = $filter['role'] ?? '';
        $status = $filter['status'] ?? '';
        $sumber = $filter['sumber'] ?? '';

        return User::query()
            ->with('penempatanAktif.kamar.gedung')
            ->when($q !== '', fn ($b) => $b->where(fn ($w) => $w
                ->where('name', 'like', "%{$q}%")
                ->orWhere('email', 'like', "%{$q}%")
                ->orWhere('nomor_induk', 'like', "%{$q}%")))
            ->when(in_array($role, Role::values(), true), fn ($b) => $b->where('role', $role))
            ->when($status === 'aktif', fn ($b) => $b->where('is_active', true))
            ->when($status === 'nonaktif', fn ($b) => $b->where('is_active', false))
            ->when($sumber === 'master', fn ($b) => $b->whereNotNull('master_user_id'))
            ->when($sumber === 'lokal', fn ($b) => $b->whereNull('master_user_id'))
            ->orderBy('role')
            ->orderBy('name')
            ->paginate(min(100, max(1, $perHalaman)))
            ->withQueryString();
    }

    public function muat(User $pengguna): User
    {
        return $pengguna->load('penempatanAktif.kamar.gedung');
    }

    /**
     * Hanya akun lokal; siswa wajib ditambahkan di Master Data (dijaga PenggunaRequest).
     *
     * @param  array<string, mixed>  $data
     * @return Hasil<User>
     */
    public function simpanLokal(array $data): Hasil
    {
        // Akun dibuat admin, jadi email dianggap terverifikasi. email_verified_at sengaja tidak
        // fillable (mencegah diisi dari request), maka diset langsung.
        $pengguna = new User($data);
        $pengguna->kategori = $pengguna->role->kategoriBawaan();
        $pengguna->email_verified_at = now();
        $pengguna->save();

        return new Hasil("Akun lokal {$pengguna->name} ditambahkan.", $pengguna);
    }

    /**
     * @param  array<string, mixed>  $data  hasil PenggunaRequest
     * @return Hasil<User>
     */
    public function perbarui(User $pengguna, User $oleh, array $data): Hasil
    {
        $role = (string) $data['role'];
        $aktif = $pengguna->dariMaster() ? $pengguna->is_active : (bool) $data['is_active'];

        if ($pengguna->is($oleh) && ($role !== Role::Admin->value || ! $aktif)) {
            throw ValidationException::withMessages(['role' => 'Anda tidak dapat menurunkan peran atau menonaktifkan akun sendiri.']);
        }

        // Kategori presensi mengikuti peran: hanya siswa yang presensi di SiBoard.
        $data['kategori'] = Role::from($role)->kategoriBawaan();

        if ($pengguna->dariMaster()) {
            // Hanya role yang lolos validasi untuk akun Master Data.
            $pengguna->update($data);

            return new Hasil("Data {$pengguna->name} diperbarui.", $this->muat($pengguna));
        }

        $gantiSandi = filled($data['password'] ?? null);
        if (! $gantiSandi) {
            unset($data['password']);
        }

        $pengguna->update($data);

        // Akun dinonaktifkan atau kata sandinya di-reset admin: semua sesi di semua perangkat dicabut.
        if (! $pengguna->is_active || $gantiSandi) {
            $pengguna->tokens()->delete();
        }

        return new Hasil("Data {$pengguna->name} diperbarui.", $this->muat($pengguna));
    }

    /**
     * @return Hasil<null>
     */
    public function hapus(User $pengguna, User $oleh): Hasil
    {
        if ($pengguna->is($oleh)) {
            throw new AksiDitolak('Anda tidak dapat menghapus akun sendiri.');
        }

        if ($pengguna->dariMaster()) {
            throw new AksiDitolak("{$pengguna->name} berasal dari Master Data dan akan muncul lagi saat sinkronisasi. Nonaktifkan atau hapus di Master Data.");
        }

        // FK restrict di database tetap menjadi pengaman terakhir; pengecekan ini memberi pesan yang jelas.
        if ($pengguna->punyaRiwayat()) {
            throw new AksiDitolak("{$pengguna->name} sudah memiliki riwayat data. Nonaktifkan akun ini sebagai gantinya.");
        }

        $pengguna->tokens()->delete();
        $pengguna->delete();

        return new Hasil("Pengguna {$pengguna->name} dihapus.");
    }
}
