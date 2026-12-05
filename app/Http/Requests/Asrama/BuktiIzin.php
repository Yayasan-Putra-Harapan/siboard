<?php

namespace App\Http\Requests\Asrama;

use Illuminate\Validation\Rules\File;

/** Aturan foto bukti izin, dipakai saat mengajukan (IzinRequest) dan mengubah (IzinUbahRequest). */
final class BuktiIzin
{
    public const MAKS_KB = 5120;

    public static function aturan(): File
    {
        // SVG tidak diterima: bisa memuat skrip.
        return File::types(['jpg', 'jpeg', 'png', 'webp'])->max(self::MAKS_KB);
    }

    /** @return array<string, string> */
    public static function pesan(): array
    {
        return [
            'bukti.required' => 'Foto bukti wajib dilampirkan.',
            'bukti.mimes' => 'Bukti harus berupa foto JPG, PNG, atau WEBP.',
            'bukti.max' => 'Ukuran foto bukti maksimal 5 MB.',
            'bukti.uploaded' => 'Foto bukti gagal diunggah. Coba foto yang lebih kecil.',
        ];
    }
}
