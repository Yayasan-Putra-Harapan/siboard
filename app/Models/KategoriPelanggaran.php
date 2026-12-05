<?php

namespace App\Models;

use App\Enums\TingkatPelanggaran;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $nama
 * @property TingkatPelanggaran $tingkat
 * @property int $poin
 * @property string|null $keterangan
 * @property bool $is_active
 */
#[Table('kategori_pelanggaran')]
#[Fillable(['nama', 'tingkat', 'poin', 'keterangan', 'is_active'])]
class KategoriPelanggaran extends Model
{
    protected function casts(): array
    {
        return [
            'tingkat' => TingkatPelanggaran::class,
            'poin' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /** @return HasMany<Pelanggaran, $this> */
    public function pelanggaran(): HasMany
    {
        return $this->hasMany(Pelanggaran::class);
    }
}
