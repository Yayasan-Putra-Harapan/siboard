<?php

namespace App\Models;

use Database\Factories\KamarFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $gedung_id
 * @property string $nama
 * @property int|null $lantai
 * @property int $kapasitas
 * @property string|null $keterangan
 * @property bool $is_active
 * @property-read Gedung $gedung
 * @property-read int|null $penghuni_aktif_count
 */
#[Table('kamar')]
#[Fillable(['gedung_id', 'nama', 'lantai', 'kapasitas', 'keterangan', 'is_active'])]
class Kamar extends Model
{
    /** @use HasFactory<KamarFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'lantai' => 'integer',
            'kapasitas' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<Gedung, $this> */
    public function gedung(): BelongsTo
    {
        return $this->belongsTo(Gedung::class);
    }

    /** @return HasMany<PenghuniKamar, $this> */
    public function penghuni(): HasMany
    {
        return $this->hasMany(PenghuniKamar::class);
    }

    /** @return HasMany<PenghuniKamar, $this> */
    public function penghuniAktif(): HasMany
    {
        return $this->hasMany(PenghuniKamar::class)->whereNull('tanggal_keluar');
    }

    public function sisaTempat(): int
    {
        $terisi = $this->penghuni_aktif_count ?? $this->penghuniAktif()->count();

        return max(0, $this->kapasitas - $terisi);
    }
}
