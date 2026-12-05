<?php

namespace App\Enums;

use App\Enums\Concerns\PunyaOpsi;

/** Status tindak lanjut pembinaan atas suatu pelanggaran. */
enum StatusPembinaan: string
{
    use PunyaOpsi;

    case Belum = 'belum';
    case Proses = 'proses';
    case Selesai = 'selesai';

    public function label(): string
    {
        return match ($this) {
            self::Belum => 'Belum Ditangani',
            self::Proses => 'Dalam Pembinaan',
            self::Selesai => 'Selesai',
        };
    }
}
