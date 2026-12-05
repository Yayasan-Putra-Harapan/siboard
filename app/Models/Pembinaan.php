<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Catatan tindakan pembinaan atas satu pelanggaran (bisa lebih dari satu kali).
 *
 * @property int $id
 * @property int $pelanggaran_id
 * @property CarbonImmutable $tanggal
 * @property string $tindakan
 * @property string|null $catatan
 * @property int $ditangani_oleh
 * @property-read User $penangan
 */
#[Table('pembinaan')]
#[Fillable(['pelanggaran_id', 'tanggal', 'tindakan', 'catatan', 'ditangani_oleh'])]
class Pembinaan extends Model
{
    protected function casts(): array
    {
        return [
            'tanggal' => 'date:Y-m-d',
        ];
    }

    /** @return BelongsTo<Pelanggaran, $this> */
    public function pelanggaran(): BelongsTo
    {
        return $this->belongsTo(Pelanggaran::class);
    }

    /** @return BelongsTo<User, $this> */
    public function penangan(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ditangani_oleh');
    }
}
