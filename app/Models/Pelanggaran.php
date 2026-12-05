<?php

namespace App\Models;

use App\Enums\StatusPembinaan;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $siswa_id
 * @property int $kategori_pelanggaran_id
 * @property CarbonImmutable $tanggal
 * @property int $poin
 * @property string|null $deskripsi
 * @property StatusPembinaan $status_pembinaan
 * @property int $dicatat_oleh
 * @property-read User $siswa
 * @property-read KategoriPelanggaran $kategori
 * @property-read User $pencatat
 */
#[Table('pelanggaran')]
#[Fillable(['siswa_id', 'kategori_pelanggaran_id', 'tanggal', 'poin', 'deskripsi', 'status_pembinaan', 'dicatat_oleh'])]
class Pelanggaran extends Model
{
    protected function casts(): array
    {
        return [
            'tanggal' => 'date:Y-m-d',
            'poin' => 'integer',
            'status_pembinaan' => StatusPembinaan::class,
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function siswa(): BelongsTo
    {
        return $this->belongsTo(User::class, 'siswa_id');
    }

    /** @return BelongsTo<KategoriPelanggaran, $this> */
    public function kategori(): BelongsTo
    {
        return $this->belongsTo(KategoriPelanggaran::class, 'kategori_pelanggaran_id');
    }

    /** @return BelongsTo<User, $this> */
    public function pencatat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dicatat_oleh');
    }

    /** @return HasMany<Pembinaan, $this> */
    public function pembinaan(): HasMany
    {
        return $this->hasMany(Pembinaan::class)->orderBy('tanggal')->orderBy('id');
    }
}
