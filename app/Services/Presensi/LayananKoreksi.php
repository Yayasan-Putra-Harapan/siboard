<?php

namespace App\Services\Presensi;

use App\Enums\KategoriPresensi;
use App\Enums\KeadaanSesi;
use App\Enums\Kehadiran;
use App\Enums\Role;
use App\Exceptions\AksiDitolak;
use App\Models\KoreksiKehadiran;
use App\Models\SesiPresensi;
use App\Models\User;
use App\Support\Hasil;
use Carbon\CarbonImmutable;

/**
 * Koreksi manual kehadiran oleh petugas (PLAN 4.14 d.2): untuk HP rusak/disita/baterai habis atau
 * GPS gagal padahal hadir. Alasan wajib, nama petugas dicatat. Musyrif: hanya siswa binaan dan
 * paling lambat H+n (config presensi.batas_koreksi_hari); admin & pengelola tidak dibatasi.
 */
final class LayananKoreksi
{
    public function __construct(private readonly JadwalSesi $jadwal) {}

    /**
     * Buat atau ganti koreksi (satu koreksi per orang, sesi, tanggal).
     *
     * @param  array<string, mixed>  $data  hasil KoreksiKehadiranRequest
     * @return Hasil<KoreksiKehadiran>
     */
    public function simpan(User $petugas, array $data): Hasil
    {
        $target = User::query()->findOrFail((int) $data['user_id']);
        $sesi = SesiPresensi::query()->findOrFail((int) $data['sesi_presensi_id']);
        $tanggal = CarbonImmutable::createFromFormat('!Y-m-d', (string) $data['tanggal'], now()->getTimezone());
        if (! $tanggal instanceof CarbonImmutable) {
            throw new AksiDitolak('Tanggal tidak valid.', 422);
        }

        $this->pastikanBoleh($petugas, $target, $tanggal);

        if (! $this->jadwal->untuk($target, $tanggal)->contains('id', $sesi->id)) {
            throw new AksiDitolak("Sesi {$sesi->nama} tidak wajib untuk {$target->name} pada {$tanggal->translatedFormat('j F Y')}.", 422);
        }
        if ($sesi->keadaan(now()) === KeadaanSesi::BelumDibuka && $tanggal->isToday()) {
            throw new AksiDitolak("Sesi {$sesi->nama} hari ini belum dibuka.", 422);
        }

        $status = Kehadiran::from((string) $data['status']);
        $koreksi = KoreksiKehadiran::query()->updateOrCreate(
            ['user_id' => $target->id, 'sesi_presensi_id' => $sesi->id, 'tanggal' => $tanggal->format('Y-m-d')],
            ['status' => $status, 'alasan' => trim((string) $data['alasan']), 'dicatat_oleh' => $petugas->id],
        );

        return new Hasil(
            "Kehadiran {$target->name} di {$sesi->nama} ({$tanggal->translatedFormat('j M')}) dikoreksi menjadi {$status->label()}.",
            $koreksi->load('pencatat:id,name'),
        );
    }

    /** @return Hasil<null> */
    public function hapus(User $petugas, KoreksiKehadiran $koreksi): Hasil
    {
        $koreksi->loadMissing(['user', 'sesi']);
        $this->pastikanBoleh($petugas, $koreksi->user, $koreksi->tanggal);
        $koreksi->delete();

        return new Hasil("Koreksi kehadiran {$koreksi->user->name} di {$koreksi->sesi->nama} dihapus. Status kembali dihitung otomatis.");
    }

    /** Petugas boleh mengoreksi orang itu pada tanggal itu? */
    public function boleh(User $petugas, User $target, CarbonImmutable $tanggal): bool
    {
        try {
            $this->pastikanBoleh($petugas, $target, $tanggal);

            return true;
        } catch (AksiDitolak) {
            return false;
        }
    }

    public static function batasHari(): int
    {
        return max(0, (int) config('presensi.batas_koreksi_hari', 2));
    }

    /** Tanpa batas H+n: admin & pengelola. */
    public static function tanpaBatas(User $petugas): bool
    {
        return $petugas->punyaRole(Role::Admin, Role::Pengelola);
    }

    private function pastikanBoleh(User $petugas, User $target, CarbonImmutable $tanggal): void
    {
        if (! $petugas->role->petugasAsrama()) {
            throw AksiDitolak::terlarang('Hanya petugas asrama yang bisa mengoreksi kehadiran.');
        }

        // Hanya siswa asrama; kehadiran guru & karyawan dikelola aplikasi Presensi Pegawai.
        if ($target->kategori !== KategoriPresensi::Siswa) {
            throw new AksiDitolak('Hanya kehadiran siswa asrama yang dicatat di SiBoard.', 422);
        }

        $petugas->pastikanBolehMelihatSiswa($target);

        if ($tanggal->greaterThan(now()->startOfDay())) {
            throw new AksiDitolak('Tidak bisa mengoreksi kehadiran untuk tanggal yang belum tiba.', 422);
        }

        $batas = now()->startOfDay()->subDays(self::batasHari());
        if (! self::tanpaBatas($petugas) && $tanggal->lessThan($batas)) {
            throw AksiDitolak::terlarang(
                'Koreksi paling lambat H+'.self::batasHari().' (sejak '.$batas->translatedFormat('j F Y').'). Untuk tanggal sebelumnya, hubungi pengelola asrama.'
            );
        }
    }
}
