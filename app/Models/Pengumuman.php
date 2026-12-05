<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string $judul
 * @property string $isi
 * @property list<string>|null $target_role NULL / [] = semua pengguna
 * @property bool $disematkan
 * @property CarbonImmutable|null $terbit_at NULL = draf
 * @property int $penulis_id
 * @property-read User $penulis
 */
#[Table('pengumuman')]
#[Fillable(['judul', 'isi', 'target_role', 'disematkan', 'terbit_at', 'penulis_id'])]
class Pengumuman extends Model
{
    protected function casts(): array
    {
        return [
            'target_role' => 'array',
            'disematkan' => 'boolean',
            'terbit_at' => 'datetime:Y-m-d\TH:i',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function penulis(): BelongsTo
    {
        return $this->belongsTo(User::class, 'penulis_id');
    }

    /**
     * Pengumuman yang sudah terbit dan ditujukan ke role pengguna ini.
     *
     * @param  Builder<Pengumuman>  $query
     */
    #[Scope]
    protected function untuk(Builder $query, User $user): void
    {
        $query->whereNotNull('terbit_at')
            ->where('terbit_at', '<=', now())
            ->where(fn (Builder $q) => $q
                ->whereNull('target_role')
                ->orWhereJsonLength('target_role', 0)
                ->orWhereJsonContains('target_role', $user->role->value));
    }
}
