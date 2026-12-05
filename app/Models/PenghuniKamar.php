<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Riwayat penempatan siswa di kamar. tanggal_keluar NULL = masih menghuni.
 *
 * @property int $id
 * @property int $kamar_id
 * @property int $user_id
 * @property string|null $no_kasur
 * @property CarbonImmutable $tanggal_masuk
 * @property CarbonImmutable|null $tanggal_keluar
 * @property string|null $alasan_keluar
 * @property string|null $keterangan
 * @property-read Kamar $kamar
 * @property-read User $user
 */
#[Table('penghuni_kamar')]
#[Fillable(['kamar_id', 'user_id', 'no_kasur', 'tanggal_masuk', 'tanggal_keluar', 'alasan_keluar', 'keterangan'])]
class PenghuniKamar extends Model
{
    protected function casts(): array
    {
        return [
            'tanggal_masuk' => 'date:Y-m-d',
            'tanggal_keluar' => 'date:Y-m-d',
        ];
    }

    /** @return BelongsTo<Kamar, $this> */
    public function kamar(): BelongsTo
    {
        return $this->belongsTo(Kamar::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
