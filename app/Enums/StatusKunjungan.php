<?php

namespace App\Enums;

use App\Enums\Concerns\PunyaOpsi;

/** Status kunjungan orang tua/wali. */
enum StatusKunjungan: string
{
    use PunyaOpsi;

    case Dijadwalkan = 'dijadwalkan';
    case Berlangsung = 'berlangsung';
    case Selesai = 'selesai';
    case Batal = 'batal';

    public function label(): string
    {
        return match ($this) {
            self::Dijadwalkan => 'Dijadwalkan',
            self::Berlangsung => 'Berlangsung',
            self::Selesai => 'Selesai',
            self::Batal => 'Batal',
        };
    }
}
