<?php

namespace App\Models;

use App\Enums\StatusKesehatan;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property int $id
 * @property int $siswa_id
 * @property CarbonImmutable $tanggal
 * @property string $keluhan
 * @property string|null $suhu
 * @property string|null $tindakan
 * @property StatusKesehatan $status
 * @property int $dicatat_oleh
 * @property-read User $siswa
 */
#[Table('catatan_kesehatan')]
#[Fillable(['siswa_id', 'tanggal', 'keluhan', 'suhu', 'tindakan', 'status', 'dicatat_oleh'])]
class CatatanKesehatan extends Model
{
    protected function casts(): array
    {
        return [
            'tanggal' => 'datetime:Y-m-d\TH:i',
            'suhu' => 'decimal:1',
            'status' => StatusKesehatan::class,
        ];
    }

    /**
     * Izin sakit yang diberikan petugas dari catatan ini.
     *
     * @return HasOne<Izin, $this>
     */
    public function izinSakit(): HasOne
    {
        return $this->hasOne(Izin::class, 'catatan_kesehatan_id')->latestOfMany();
    }

    /** @return BelongsTo<User, $this> */
    public function siswa(): BelongsTo
    {
        return $this->belongsTo(User::class, 'siswa_id');
    }

    /** @return BelongsTo<User, $this> */
    public function pencatat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dicatat_oleh');
    }
}
