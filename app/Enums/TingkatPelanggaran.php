<?php

namespace App\Enums;

use App\Enums\Concerns\PunyaOpsi;

/** Tingkat pelanggaran tata tertib asrama. */
enum TingkatPelanggaran: string
{
    use PunyaOpsi;

    case Ringan = 'ringan';
    case Sedang = 'sedang';
    case Berat = 'berat';

    public function label(): string
    {
        return match ($this) {
            self::Ringan => 'Ringan',
            self::Sedang => 'Sedang',
            self::Berat => 'Berat',
        };
    }
}
