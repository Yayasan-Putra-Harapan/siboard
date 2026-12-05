<?php

namespace App\Services;

use App\Enums\JenisGedung;
use App\Enums\Role;
use App\Models\Gedung;
use App\Models\Kamar;
use App\Models\KategoriPelanggaran;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Daftar pilihan dinamis ({value, label}) untuk isian formulir. Semua daftar siswa/gedung sudah
 * dibatasi wilayah binaan pengguna. API: GET /opsi/*. Web: dikirim sebagai props halaman.
 */
final class LayananOpsi
{
    /** @return list<array{value: string, label: string}> */
    public function siswa(User $pengguna): array
    {
        return $this->opsi(
            $pengguna->siswaTerlihat()->where('is_active', true)->orderBy('name')->get(),
            fn (User $s) => self::labelSiswa($s),
        );
    }

    /**
     * Siswa aktif yang belum menghuni kamar mana pun; `peruntukan` L/P menyaring jenis kelamin.
     *
     * @return list<array{value: string, label: string}>
     */
    public function siswaTanpaKamar(?string $peruntukan = null): array
    {
        $peruntukan = in_array($peruntukan, ['L', 'P'], true) ? $peruntukan : null;

        return $this->opsi(
            User::query()
                ->where('role', Role::Siswa)
                ->where('is_active', true)
                ->whereDoesntHave('penempatanAktif')
                ->when($peruntukan !== null, fn ($q) => $q->where(fn ($w) => $w->where('jenis_kelamin', $peruntukan)->orWhereNull('jenis_kelamin')))
                ->orderBy('name')
                ->get(),
            fn (User $s) => self::labelSiswa($s),
        );
    }

    /**
     * Gedung asrama yang terlihat (musyrif: gedung binaan).
     *
     * @return list<array{value: string, label: string}>
     */
    public function gedungAsrama(User $pengguna): array
    {
        return $this->opsi(
            Gedung::query()
                ->where('jenis', JenisGedung::Asrama)
                ->when($pengguna->punyaRole(Role::Musyrif), fn (Builder $q) => $q->whereIn('id', $pengguna->gedungBinaan()->select('gedung.id')))
                ->orderBy('kode')
                ->get(),
            fn (Gedung $g) => $g->nama,
        );
    }

    /**
     * Kamar aktif yang masih punya tempat; `kecuali` untuk tujuan pindah kamar.
     *
     * @return list<array{value: string, label: string}>
     */
    public function kamarTersedia(int $kecuali = 0): array
    {
        $kamar = Kamar::query()
            ->with('gedung:id,nama')
            ->withCount('penghuniAktif')
            ->when($kecuali > 0, fn ($q) => $q->whereKeyNot($kecuali))
            ->where('is_active', true)
            ->whereHas('gedung', fn ($q) => $q->where('jenis', JenisGedung::Asrama)->where('is_active', true))
            ->orderBy('gedung_id')
            ->orderBy('nama')
            ->get()
            ->filter(fn (Kamar $k) => $k->sisaTempat() > 0);

        return $this->opsi($kamar, fn (Kamar $k) => "{$k->gedung->nama} · {$k->nama} (sisa {$k->sisaTempat()})");
    }

    /** @return list<array{value: string, label: string}> */
    public function musyrif(): array
    {
        return $this->opsi(
            User::query()->where('role', Role::Musyrif)->where('is_active', true)->orderBy('name')->get(),
            fn (User $m) => $m->name,
        );
    }

    /** @return list<array{value: string, label: string}> */
    public function kategoriPelanggaran(): array
    {
        return $this->opsi(
            KategoriPelanggaran::query()
                ->where('is_active', true)
                ->orderByRaw("FIELD(tingkat, 'ringan', 'sedang', 'berat')")
                ->orderBy('nama')
                ->get(),
            fn (KategoriPelanggaran $k) => "{$k->nama} ({$k->tingkat->label()}, {$k->poin} poin)",
        );
    }

    public static function labelSiswa(User $s): string
    {
        return $s->nomor_induk ? "{$s->name} ({$s->nomor_induk})" : $s->name;
    }

    /**
     * @template TModel of Model
     *
     * @param  iterable<TModel>  $model
     * @param  callable(TModel): string  $label
     * @return list<array{value: string, label: string}>
     */
    private function opsi(iterable $model, callable $label): array
    {
        $hasil = [];
        foreach ($model as $m) {
            $hasil[] = ['value' => (string) $m->getKey(), 'label' => $label($m)];
        }

        return $hasil;
    }
}
