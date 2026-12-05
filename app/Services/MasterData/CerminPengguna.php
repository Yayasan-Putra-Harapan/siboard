<?php

namespace App\Services\MasterData;

use App\Enums\Role;
use App\Enums\StatusMaster;
use App\Models\User;
use App\Services\MasterData\Data\PenggunaMaster;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Menulis akun Master Data ke tabel cermin `users`. Dipakai sinkronisasi massal dan login
 * (akun baru langsung disalin saat pertama kali masuk).
 *
 * Kolom Master Data selalu ditimpa. Peran khusus SiBoard (admin, pengelola, musyrif) & kategori yang
 * diubah admin tidak ditimpa; peran guru/karyawan mengikuti Master Data (lihat jagaPeran).
 * Akun yang berubah menjadi tidak aktif otomatis keluar dari kamar dan dikeluarkan dari semua perangkat.
 */
final class CerminPengguna
{
    public function __construct(private readonly PemetaanPengguna $pemetaan) {}

    public function simpan(PenggunaMaster $p, RingkasanSinkron $catat): ?User
    {
        $dalamCakupan = $this->pemetaan->masukCakupan($p);
        $status = $this->pemetaan->status($p);

        if (! $dalamCakupan && $status->aktif()) {
            $status = StatusMaster::DiLuarCakupan;
        }

        $user = User::query()->where('master_user_id', $p->id)->first();
        $ditautkan = false;

        if ($user === null && $dalamCakupan) {
            $user = $this->akunLokalYangSama($p);
            $ditautkan = $user !== null;
        }

        if ($user === null) {
            // Akun di luar cakupan atau yang sudah tidak aktif (alumni, pegawai keluar) tidak perlu disalin.
            if (! $dalamCakupan || ! $status->aktif()) {
                $catat->tambah('dilewati');

                return null;
            }

            return $this->buat($p, $catat);
        }

        return $this->perbarui($user, $p, $status, $ditautkan, $catat);
    }

    /**
     * Akun cermin yang tidak lagi dikirim Master Data (dihapus permanen di sana).
     *
     * @param  list<int>  $idTerlihat  users.id Master Data yang ada di sinkronisasi ini
     */
    public function tandaiYangHilang(array $idTerlihat, RingkasanSinkron $catat): void
    {
        $hilang = User::query()
            ->whereNotNull('master_user_id')
            ->whereNotIn('master_user_id', $idTerlihat)
            ->where(fn ($q) => $q
                ->where('is_active', true)
                ->orWhereNull('status_master')
                ->orWhere('status_master', '!=', StatusMaster::Dihapus->value))
            ->get();

        foreach ($hilang as $user) {
            $aktifSebelumnya = $user->is_active;
            $user->forceFill([
                'status_master' => StatusMaster::Dihapus,
                'is_active' => false,
                'synced_at' => now(),
            ]);

            DB::transaction(function () use ($user, $aktifSebelumnya, $catat) {
                $user->save();

                if ($aktifSebelumnya) {
                    $this->akhiriAkses($user, StatusMaster::Dihapus, $catat);
                    $catat->tambah('dinonaktifkan');
                }
            });

            $catat->tambah('hilang');
        }
    }

    private function buat(PenggunaMaster $p, RingkasanSinkron $catat): ?User
    {
        $peran = $this->pemetaan->peranBawaan($p);

        $user = new User;
        $user->forceFill($this->pemetaan->atribut($p) + [
            'role' => $peran,
            'kategori' => $peran->kategoriBawaan(),
            // Login lewat Master Data, kata sandi tidak disimpan di SiBoard.
            'password' => null,
            'status_master' => StatusMaster::Aktif,
            'is_active' => true,
            'email_verified_at' => now(),
            'synced_at' => now(),
        ]);

        if (! $this->simpanAman($user, $p, $catat, function () use ($user): void {
            $user->save();
        })) {
            return null;
        }

        $catat->tambah('dibuat');

        return $user;
    }

    private function perbarui(User $user, PenggunaMaster $p, StatusMaster $status, bool $ditautkan, RingkasanSinkron $catat): ?User
    {
        $aktifSebelumnya = $user->is_active;
        $musyrifSebelumnya = $user->role === Role::Musyrif;

        $user->forceFill($this->pemetaan->atribut($p) + [
            'status_master' => $status,
            'is_active' => $status->aktif(),
        ]);

        if ($ditautkan) {
            // Sejak tertaut, kata sandi mengikuti Master Data.
            $user->password = null;
        }

        $this->jagaPeran($user, $p);
        $berubah = $user->isDirty();
        $user->synced_at = now();

        $tersimpan = $this->simpanAman($user, $p, $catat, function () use ($user, $aktifSebelumnya, $musyrifSebelumnya, $status, $catat) {
            $user->save();

            // Peran musyrif dicabut di Master Data: penugasan gedung binaannya ikut dilepas.
            if ($musyrifSebelumnya && $user->role !== Role::Musyrif && $user->gedungBinaan()->detach() > 0) {
                $catat->tambah('penugasan_musyrif_dilepas');
            }

            if ($aktifSebelumnya && ! $user->is_active) {
                $this->akhiriAkses($user, $status, $catat);
                $catat->tambah('dinonaktifkan');
            } elseif (! $aktifSebelumnya && $user->is_active) {
                $catat->tambah('diaktifkan_kembali');
            }
        });

        if (! $tersimpan) {
            return null;
        }

        $catat->tambah(match (true) {
            $ditautkan => 'ditautkan',
            $berubah => 'diperbarui',
            default => 'tetap',
        });

        return $user;
    }

    /**
     * Peran SiBoard harus cocok dengan Master Data:
     *  - siswa selalu berperan siswa;
     *  - pegawai berperan guru/karyawan/musyrif selalu mengikuti peran di Master Data (semua data
     *    peran terpusat di sana, termasuk musyrif sejak 2026-12-05);
     *  - pengelola & admin adalah hak akses khusus SiBoard yang diberikan admin: tidak ditimpa.
     * Kategori presensi selalu mengikuti peran (hanya siswa yang presensi di SiBoard).
     */
    private function jagaPeran(User $user, PenggunaMaster $p): void
    {
        if ($p->jenis() === 'siswa' || PemetaanPengguna::peranTurunanMaster($user->role)) {
            $user->role = $this->pemetaan->peranBawaan($p);
        }

        // Kategori presensi selalu mengikuti peran: hanya siswa yang presensi di SiBoard.
        $user->kategori = $user->role->kategoriBawaan();
    }

    /** Siswa yang lulus/mutasi/keluar/dihapus keluar dari kamar; semua token dicabut. */
    private function akhiriAkses(User $user, StatusMaster $status, RingkasanSinkron $catat): void
    {
        $penempatan = $user->penempatanAktif()->first();

        if ($penempatan !== null) {
            $penempatan->update([
                'tanggal_keluar' => now()->format('Y-m-d'),
                'alasan_keluar' => "Otomatis dari Master Data: {$status->label()}",
            ]);
            $catat->tambah('penempatan_ditutup');
        }

        $user->tokens()->delete();
    }

    /** Akun lokal (dibuat sebelum integrasi) dengan email sama ditautkan, bukan diduplikasi. */
    private function akunLokalYangSama(PenggunaMaster $p): ?User
    {
        return User::query()
            ->whereNull('master_user_id')
            ->where('email', Str::lower($p->email))
            ->first();
    }

    /**
     * Nomor induk yang sudah dipakai akun lain dicatat sebagai konflik untuk
     * diselesaikan admin; akun lain tetap disinkronkan.
     *
     * @param  callable(): void  $tulis
     */
    private function simpanAman(User $user, PenggunaMaster $p, RingkasanSinkron $catat, callable $tulis): bool
    {
        try {
            DB::transaction(fn () => $tulis());

            return true;
        } catch (UniqueConstraintViolationException) {
            $catat->konflik(
                "{$p->nama} (ID Master Data {$p->id}): nomor induk sudah dipakai akun lain di SiBoard.",
            );

            return false;
        }
    }
}
