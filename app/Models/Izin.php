<?php

namespace App\Models;

use App\Enums\JenisIzin;
use App\Enums\StatusIzin;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $siswa_id
 * @property JenisIzin $jenis
 * @property string $alasan
 * @property string|null $tujuan
 * @property string|null $penjemput
 * @property string|null $bukti_path foto bukti di disk privat
 * @property int|null $catatan_kesehatan_id izin sakit yang diberikan dari catatan kesehatan
 * @property string|null $kelompok kode dispensasi massal
 * @property CarbonImmutable $mulai
 * @property CarbonImmutable $rencana_kembali
 * @property StatusIzin $status
 * @property int $diajukan_oleh
 * @property int|null $diproses_oleh
 * @property CarbonImmutable|null $diproses_at
 * @property string|null $catatan_petugas
 * @property CarbonImmutable|null $keluar_at
 * @property CarbonImmutable|null $kembali_at
 * @property-read User $siswa
 * @property-read User $pengaju
 * @property-read User|null $pemroses
 */
#[Table('izin')]
#[Fillable([
    'siswa_id', 'jenis', 'alasan', 'tujuan', 'penjemput', 'bukti_path', 'catatan_kesehatan_id', 'kelompok', 'mulai', 'rencana_kembali', 'status',
    'diajukan_oleh', 'diproses_oleh', 'diproses_at', 'catatan_petugas', 'keluar_at', 'kembali_at',
])]
class Izin extends Model
{
    protected function casts(): array
    {
        return [
            'jenis' => JenisIzin::class,
            'status' => StatusIzin::class,
            'mulai' => 'datetime:Y-m-d\TH:i',
            'rencana_kembali' => 'datetime:Y-m-d\TH:i',
            'diproses_at' => 'datetime:Y-m-d\TH:i',
            'keluar_at' => 'datetime:Y-m-d\TH:i',
            'kembali_at' => 'datetime:Y-m-d\TH:i',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function siswa(): BelongsTo
    {
        return $this->belongsTo(User::class, 'siswa_id');
    }

    /** @return BelongsTo<User, $this> */
    public function pengaju(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diajukan_oleh');
    }

    /** @return BelongsTo<User, $this> */
    public function pemroses(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diproses_oleh');
    }

    /**
     * Terlambat kembali: sudah kembali melewati rencana, atau masih di luar padahal rencana sudah lewat.
     */
    public function terlambatKembali(?CarbonInterface $sekarang = null): bool
    {
        $sekarang ??= now();

        return match ($this->status) {
            StatusIzin::Kembali => $this->kembali_at !== null && $this->kembali_at->gt($this->rencana_kembali),
            StatusIzin::Keluar => $sekarang->gt($this->rencana_kembali),
            default => false,
        };
    }
}
