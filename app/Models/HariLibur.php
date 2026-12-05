<?php

namespace App\Models;

use App\Enums\KategoriPresensi;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Hari libur presensi untuk kategori tertentu. Semua sesi kategori itu pada rentang tanggalnya
 * tidak wajib (tidak dihitung alpa).
 *
 * @property int $id
 * @property CarbonImmutable $mulai
 * @property CarbonImmutable $selesai
 * @property string $keterangan
 * @property list<string> $kategori
 */
#[Table('hari_libur')]
#[Fillable(['mulai', 'selesai', 'keterangan', 'kategori'])]
class HariLibur extends Model
{
    protected function casts(): array
    {
        return [
            'mulai' => 'date:Y-m-d',
            'selesai' => 'date:Y-m-d',
            'kategori' => 'array',
        ];
    }

    public function berlaku(CarbonInterface $tanggal, KategoriPresensi $kategori): bool
    {
        $hari = $tanggal->format('Y-m-d');

        return $this->mulai->format('Y-m-d') <= $hari
            && $this->selesai->format('Y-m-d') >= $hari
            && in_array($kategori->value, $this->kategori, true);
    }
}
