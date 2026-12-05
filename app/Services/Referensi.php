<?php

namespace App\Services;

use App\Enums\JenisGedung;
use App\Enums\JenisIzin;
use App\Enums\KeadaanSesi;
use App\Enums\Role;
use App\Enums\StatusIzin;
use App\Enums\StatusKesehatan;
use App\Enums\StatusKunjungan;
use App\Enums\StatusMaster;
use App\Enums\StatusPembinaan;
use App\Enums\TingkatPelanggaran;
use App\Support\Hari;

/**
 * Nilai tetap (enum) untuk isian pilihan. API: GET /referensi. Web: prop bersama `referensi`
 * yang dikirim sekali per sesi (Inertia shareOnce).
 */
final class Referensi
{
    public const HUBUNGAN_PENGUNJUNG = ['Ayah', 'Ibu', 'Wali', 'Saudara', 'Lainnya'];

    /** @return array<string, mixed> */
    public static function data(): array
    {
        return [
            'role' => Role::options(),
            // Hari ISO-8601 untuk sesi presensi: value "1" = Senin ... "7" = Minggu.
            'hari' => Hari::options(),
            'keadaanSesi' => KeadaanSesi::options(),
            'jenisGedung' => JenisGedung::options(),
            'jenisIzin' => JenisIzin::options(),
            'statusIzin' => StatusIzin::options(),
            'tingkatPelanggaran' => TingkatPelanggaran::options(),
            'statusPembinaan' => StatusPembinaan::options(),
            'statusKunjungan' => StatusKunjungan::options(),
            'statusKesehatan' => StatusKesehatan::options(),
            'hubunganPengunjung' => array_map(fn (string $h) => ['value' => $h, 'label' => $h], self::HUBUNGAN_PENGUNJUNG),
            'statusMaster' => StatusMaster::options(),
            'sumberData' => [
                ['value' => 'master', 'label' => 'Master Data'],
                ['value' => 'lokal', 'label' => 'Lokal SiBoard'],
            ],
            // Tautan "ubah di Master Data" untuk data yang dikunci.
            'masterData' => ['webUrl' => config('master_data.web_url')],
        ];
    }
}
