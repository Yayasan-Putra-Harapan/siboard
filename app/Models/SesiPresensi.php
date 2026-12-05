<?php

namespace App\Models;

use App\Enums\KategoriPresensi;
use App\Enums\KeadaanSesi;
use App\Support\Hari;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Jendela waktu presensi yang diatur admin/pengelola (mis. "Sesi Pagi" 06.30–07.30).
 *
 * Sesi 04.15–05.00 dibuka pukul 04.15:00 dan ditutup tepat pukul 05.00:00, sehingga sesi yang
 * bersambung (06.00–07.00 lalu 07.00–08.00) tidak bentrok. Batas tepat waktu dibaca "sampai pukul":
 * batas 04.30 berarti presensi s.d. 04.30:59 masih tepat waktu. Jendela tidak melewati tengah malam
 * (jam_selesai > jam_mulai).
 *
 * @property int $id
 * @property string $nama
 * @property list<string> $kategori nilai KategoriPresensi
 * @property list<int> $hari ISO-8601, 1 = Senin ... 7 = Minggu
 * @property string $jam_mulai HH:MM:SS
 * @property string $jam_selesai HH:MM:SS
 * @property string|null $batas_tepat_waktu HH:MM:SS
 * @property string|null $peruntukan L / P / null (khusus sesi siswa)
 * @property string|null $keterangan
 * @property bool $is_active
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Table('sesi_presensi')]
#[Fillable(['nama', 'kategori', 'hari', 'jam_mulai', 'jam_selesai', 'batas_tepat_waktu', 'peruntukan', 'keterangan', 'is_active'])]
class SesiPresensi extends Model
{
    protected function casts(): array
    {
        return [
            'kategori' => 'array',
            'hari' => 'array',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Gedung yang poligonnya sah untuk presensi sesi ini.
     *
     * @return BelongsToMany<Gedung, $this>
     */
    public function gedung(): BelongsToMany
    {
        return $this->belongsToMany(Gedung::class, 'gedung_sesi_presensi');
    }

    /** @param  Builder<self>  $query */
    #[Scope]
    protected function aktif(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /** @param  Builder<self>  $query */
    #[Scope]
    protected function urutJam(Builder $query): void
    {
        $query->orderBy('jam_mulai')->orderBy('nama');
    }

    /* ------------------------------------------------------------------ aturan berlaku */

    public function untukKategori(?KategoriPresensi $kategori): bool
    {
        return $kategori !== null && in_array($kategori->value, $this->kategori, true);
    }

    public function khususSiswa(): bool
    {
        return $this->kategori === [KategoriPresensi::Siswa->value];
    }

    /** Sesi aktif dan hari tanggal itu termasuk hari berlakunya. */
    public function berlakuPada(CarbonInterface $tanggal): bool
    {
        return $this->is_active && in_array($tanggal->dayOfWeekIso, array_map('intval', $this->hari), true);
    }

    /** Peruntukan putra/putri cocok dengan jenis kelamin (sesi tanpa peruntukan cocok untuk semua). */
    public function cocokUntukJenisKelamin(?string $jenisKelamin): bool
    {
        return $this->peruntukan === null || $this->peruntukan === $jenisKelamin;
    }

    /* ------------------------------------------------------------------ waktu */

    /**
     * Saat dibuka dan saat ditutup (eksklusif) pada tanggal tertentu.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function jendela(CarbonInterface $tanggal): array
    {
        $hari = $tanggal->format('Y-m-d');

        return [
            CarbonImmutable::parse("{$hari} {$this->jam_mulai}", $tanggal->getTimezone()),
            CarbonImmutable::parse("{$hari} {$this->jam_selesai}", $tanggal->getTimezone()),
        ];
    }

    /** Keadaan jendela pada saat tertentu (tanggal diambil dari $waktu itu sendiri). */
    public function keadaan(CarbonInterface $waktu): KeadaanSesi
    {
        [$buka, $tutup] = $this->jendela($waktu);

        return match (true) {
            $waktu->lessThan($buka) => KeadaanSesi::BelumDibuka,
            $waktu->lessThan($tutup) => KeadaanSesi::Dibuka,
            default => KeadaanSesi::Ditutup,
        };
    }

    /** Presensi pada $waktu tepat waktu? Selalu true bila sesi tidak punya batas. */
    public function tepatWaktu(CarbonInterface $waktu): bool
    {
        if ($this->batas_tepat_waktu === null) {
            return true;
        }

        $batas = CarbonImmutable::parse("{$waktu->format('Y-m-d')} {$this->batas_tepat_waktu}", $waktu->getTimezone())->addMinute();

        return $waktu->lessThan($batas);
    }

    /** "04:15:00" → "04:15". */
    public static function jamPendek(?string $jam): ?string
    {
        return $jam === null ? null : substr($jam, 0, 5);
    }

    public function labelHari(): string
    {
        return Hari::label($this->hari);
    }

    /** "04.15–05.00" (penulisan jam bahasa Indonesia). */
    public function labelJam(): string
    {
        return str_replace(':', '.', self::jamPendek($this->jam_mulai).'–'.self::jamPendek($this->jam_selesai));
    }
}
