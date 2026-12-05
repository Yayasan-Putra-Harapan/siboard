<?php

namespace App\Models;

use App\Enums\StatusKunjungan;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $siswa_id
 * @property string $nama_pengunjung
 * @property string $hubungan
 * @property string|null $no_hp
 * @property int $jumlah_orang
 * @property CarbonImmutable $jadwal
 * @property StatusKunjungan $status
 * @property CarbonImmutable|null $check_in_at
 * @property CarbonImmutable|null $check_out_at
 * @property string|null $catatan
 * @property int $dicatat_oleh
 * @property-read User $siswa
 */
#[Table('kunjungan')]
#[Fillable([
    'siswa_id', 'nama_pengunjung', 'hubungan', 'no_hp', 'jumlah_orang', 'jadwal', 'status',
    'check_in_at', 'check_out_at', 'catatan', 'dicatat_oleh',
])]
class Kunjungan extends Model
{
    protected function casts(): array
    {
        return [
            'jumlah_orang' => 'integer',
            'jadwal' => 'datetime:Y-m-d\TH:i',
            'status' => StatusKunjungan::class,
            'check_in_at' => 'datetime:Y-m-d\TH:i',
            'check_out_at' => 'datetime:Y-m-d\TH:i',
        ];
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
