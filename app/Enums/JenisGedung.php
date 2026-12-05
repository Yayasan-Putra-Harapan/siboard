<?php

namespace App\Enums;

use App\Enums\Concerns\PunyaOpsi;

/** Jenis bangunan di lahan yayasan. */
enum JenisGedung: string
{
    use PunyaOpsi;

    case Asrama = 'asrama';
    case Sekolah = 'sekolah';
    case Masjid = 'masjid';
    case Kantor = 'kantor';
    case Lainnya = 'lainnya';

    public function label(): string
    {
        return match ($this) {
            self::Asrama => 'Asrama',
            self::Sekolah => 'Sekolah',
            self::Masjid => 'Masjid',
            self::Kantor => 'Kantor',
            self::Lainnya => 'Lainnya',
        };
    }
}
