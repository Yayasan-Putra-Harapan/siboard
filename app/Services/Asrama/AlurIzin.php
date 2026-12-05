<?php

namespace App\Services\Asrama;

use App\Enums\JenisIzin;
use App\Enums\StatusIzin;
use App\Models\Izin;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Aturan transisi status izin. Satu sumber untuk controller (eksekusi) dan frontend (tombol yang tampil).
 *
 *   setujui / tolak : petugas, dari "diajukan"
 *   batalkan        : siswa pemilik atau petugas, dari "diajukan"; dispensasi: petugas, dari "disetujui"
 *   keluar          : petugas, dari "disetujui" (bukan izin sakit / dispensasi)
 *   kembali         : petugas, dari "keluar"; untuk izin sakit & dispensasi langsung dari "disetujui"
 */
final class AlurIzin
{
    public const AKSI = ['setujui', 'tolak', 'batalkan', 'keluar', 'kembali'];

    /** @return list<string> */
    public function aksiTersedia(Izin $izin, User $user): array
    {
        return array_values(array_filter(self::AKSI, fn (string $aksi) => $this->boleh($izin, $user, $aksi)));
    }

    public function boleh(Izin $izin, User $user, string $aksi): bool
    {
        $petugas = $user->role->petugasAsrama() && $user->bolehMelihatSiswa($izin->siswa_id);
        $pemilik = $user->id === $izin->siswa_id;

        return match ($aksi) {
            'setujui', 'tolak' => $petugas && $izin->status === StatusIzin::Diajukan,
            'batalkan' => (($petugas || $pemilik) && $izin->status === StatusIzin::Diajukan)
                // Siswa batal ikut kegiatan: dispensasinya dibatalkan petugas, sesi kembali wajib.
                || ($petugas && $izin->jenis === JenisIzin::Dispensasi && $izin->status === StatusIzin::Disetujui),
            'keluar' => $petugas && $izin->status === StatusIzin::Disetujui && ! $izin->jenis->tanpaKeluar(),
            'kembali' => $petugas && (
                $izin->status === StatusIzin::Keluar
                || ($izin->status === StatusIzin::Disetujui && $izin->jenis->tanpaKeluar())
            ),
            default => false,
        };
    }

    /**
     * @throws ValidationException
     */
    public function jalankan(Izin $izin, User $user, string $aksi, ?string $catatan = null): Izin
    {
        if (! $this->boleh($izin, $user, $aksi)) {
            throw ValidationException::withMessages([
                'aksi' => "Izin berstatus \"{$izin->status->label()}\" tidak dapat di-{$aksi}.",
            ]);
        }

        if ($aksi === 'tolak' && blank($catatan)) {
            throw ValidationException::withMessages(['catatan' => 'Alasan penolakan wajib diisi.']);
        }

        $sekarang = now();

        $perubahan = match ($aksi) {
            'setujui' => ['status' => StatusIzin::Disetujui, 'diproses_oleh' => $user->id, 'diproses_at' => $sekarang],
            'tolak' => ['status' => StatusIzin::Ditolak, 'diproses_oleh' => $user->id, 'diproses_at' => $sekarang],
            'batalkan' => ['status' => StatusIzin::Dibatalkan],
            'keluar' => ['status' => StatusIzin::Keluar, 'keluar_at' => $sekarang],
            'kembali' => ['status' => StatusIzin::Kembali, 'kembali_at' => $sekarang],
            default => throw new \InvalidArgumentException("Aksi izin tidak dikenal: {$aksi}"),
        };

        if (filled($catatan)) {
            $perubahan['catatan_petugas'] = $catatan;
        }

        $izin->update($perubahan);

        return $izin;
    }

    public static function labelAksi(string $aksi): string
    {
        return match ($aksi) {
            'setujui' => 'disetujui',
            'tolak' => 'ditolak',
            'batalkan' => 'dibatalkan',
            'keluar' => 'dicatat keluar',
            'kembali' => 'dicatat kembali',
            default => $aksi,
        };
    }
}
