<?php

namespace App\Enums;

use App\Enums\Concerns\PunyaOpsi;

/** Status catatan kesehatan siswa. */
enum StatusKesehatan: string
{
    use PunyaOpsi;

    case Observasi = 'observasi';
    case Istirahat = 'istirahat';
    case Dirujuk = 'dirujuk';
    case Sembuh = 'sembuh';

    public function label(): string
    {
        return match ($this) {
            self::Observasi => 'Observasi',
            self::Istirahat => 'Istirahat',
            self::Dirujuk => 'Dirujuk',
            self::Sembuh => 'Sembuh',
        };
    }
}
