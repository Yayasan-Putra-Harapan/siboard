<?php

namespace App\Models;

use App\Enums\JenisGedung;
use Carbon\CarbonImmutable;
use Database\Factories\GedungFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

/**
 * Gedung di lahan yayasan. Gedung dengan master_bangunan_id adalah cermin bangunan Master Data:
 * kode dan nama mengikuti Master Data, sedangkan jenis, peruntukan, musyrif, kamar, dan status
 * aktif dikelola SiBoard. Poligon mengikuti `bangunan.area` Master Data bila bangunannya sudah punya
 * area (area_dari_master = true); selain itu digambar di SiBoard. Gedung tanpa master_bangunan_id
 * adalah gedung lokal.
 *
 * @property int $id
 * @property int|null $master_bangunan_id
 * @property string $kode
 * @property string $nama
 * @property JenisGedung $jenis
 * @property string|null $peruntukan L / P / null
 * @property string|null $keterangan
 * @property list<array{0: float, 1: float}>|null $poligon [[lat, lng], ...]
 * @property bool $area_dari_master
 * @property bool $is_active
 * @property CarbonImmutable|null $synced_at
 */
#[Table('gedung')]
#[Fillable(['kode', 'nama', 'jenis', 'peruntukan', 'keterangan', 'poligon', 'is_active'])]
class Gedung extends Model
{
    /** @use HasFactory<GedungFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'jenis' => JenisGedung::class,
            'poligon' => 'array',
            'area_dari_master' => 'boolean',
            'is_active' => 'boolean',
            'synced_at' => 'datetime',
        ];
    }

    public function dariMaster(): bool
    {
        return $this->master_bangunan_id !== null;
    }

    /** @return list<string> */
    public function kolomTerkunci(): array
    {
        return $this->dariMaster() ? ['kode', 'nama'] : [];
    }

    /** @return HasMany<Kamar, $this> */
    public function kamar(): HasMany
    {
        return $this->hasMany(Kamar::class);
    }

    /** @return BelongsToMany<User, $this> */
    public function musyrif(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'gedung_musyrif')->withTimestamps();
    }

    /** @return HasManyThrough<PenghuniKamar, Kamar, $this> */
    public function penghuniAktif(): HasManyThrough
    {
        return $this->hasManyThrough(PenghuniKamar::class, Kamar::class)->whereNull('penghuni_kamar.tanggal_keluar');
    }

    /**
     * Sesi presensi yang menjadikan gedung ini lokasi sah.
     *
     * @return BelongsToMany<SesiPresensi, $this>
     */
    public function sesiPresensi(): BelongsToMany
    {
        return $this->belongsToMany(SesiPresensi::class, 'gedung_sesi_presensi');
    }

    /** Area dikelola Master Data (menu Bangunan → Area), tidak bisa diubah di SiBoard. */
    public function areaTerkunci(): bool
    {
        return $this->dariMaster() && $this->area_dari_master;
    }

    public function punyaArea(): bool
    {
        return is_array($this->poligon) && count($this->poligon) >= 3;
    }
}
