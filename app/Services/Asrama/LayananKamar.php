<?php

namespace App\Services\Asrama;

use App\Enums\JenisGedung;
use App\Enums\Role;
use App\Exceptions\AksiDitolak;
use App\Http\Resources\KamarResource;
use App\Http\Resources\PenghuniKamarResource;
use App\Models\Gedung;
use App\Models\Kamar;
use App\Models\PenghuniKamar;
use App\Models\User;
use App\Support\Hasil;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Kamar & penghuni. Satu siswa hanya boleh punya satu penempatan aktif (dijaga kolom
 * penghuni_kamar.penghuni_aktif UNIQUE).
 */
final class LayananKamar
{
    /**
     * Gedung asrama yang terlihat (musyrif: gedung binaan).
     *
     * @return Builder<Gedung>
     */
    public function gedungTerlihat(User $pengguna): Builder
    {
        return Gedung::query()
            ->where('jenis', JenisGedung::Asrama)
            ->when($pengguna->punyaRole(Role::Musyrif), fn ($q) => $q->whereIn('id', $pengguna->gedungBinaan()->select('gedung.id')));
    }

    /** @return Collection<int, Kamar> */
    public function daftar(User $pengguna, int $gedungId = 0): Collection
    {
        return Kamar::query()
            ->whereIn('gedung_id', $this->gedungTerlihat($pengguna)->select('id'))
            ->when($gedungId > 0, fn ($q) => $q->where('gedung_id', $gedungId))
            ->with(['gedung', 'penghuniAktif.user:id,name'])
            ->withCount('penghuniAktif')
            ->orderBy('gedung_id')
            ->orderBy('lantai')
            ->orderBy('nama')
            ->get();
    }

    /**
     * Detail kamar + penghuni aktif + riwayat penghuni.
     *
     * @return array<string, mixed>
     */
    public function detail(User $pengguna, Kamar $kamar): array
    {
        if (! $this->gedungTerlihat($pengguna)->whereKey($kamar->gedung_id)->exists()) {
            throw AksiDitolak::terlarang('Kamar ini di luar wilayah binaan Anda.');
        }

        $kamar->load(['gedung', 'penghuni' => fn ($q) => $q->with('user:id,name,nomor_induk')->orderByDesc('tanggal_masuk')])
            ->loadCount('penghuniAktif');

        return [
            ...(new KamarResource($kamar))->resolve(),
            'penghuni_aktif' => PenghuniKamarResource::collection($kamar->penghuni->whereNull('tanggal_keluar')->values())->resolve(),
            'riwayat' => PenghuniKamarResource::collection($kamar->penghuni->whereNotNull('tanggal_keluar')->values())->resolve(),
        ];
    }

    public function muat(Kamar $kamar): Kamar
    {
        return $kamar->load('gedung')->loadCount('penghuniAktif');
    }

    /**
     * @param  array<string, mixed>  $data
     * @return Hasil<Kamar>
     */
    public function simpan(array $data): Hasil
    {
        $kamar = Kamar::query()->create($data);

        return new Hasil("Kamar {$kamar->nama} ditambahkan.", $this->muat($kamar));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return Hasil<Kamar>
     */
    public function perbarui(Kamar $kamar, array $data): Hasil
    {
        $terisi = $kamar->penghuniAktif()->count();
        if ((int) $data['kapasitas'] < $terisi) {
            throw ValidationException::withMessages(['kapasitas' => "Kapasitas tidak boleh kurang dari jumlah penghuni saat ini ({$terisi})."]);
        }

        $kamar->update($data);

        return new Hasil("Kamar {$kamar->nama} diperbarui.", $this->muat($kamar));
    }

    /** @return Hasil<null> */
    public function hapus(Kamar $kamar): Hasil
    {
        if ($kamar->penghuni()->exists()) {
            throw new AksiDitolak("Kamar {$kamar->nama} punya riwayat penghuni. Nonaktifkan kamar sebagai gantinya.");
        }

        $kamar->delete();

        return new Hasil("Kamar {$kamar->nama} dihapus.");
    }

    /**
     * Tempatkan siswa yang belum punya kamar.
     *
     * @param  array{user_id: int, no_kasur?: string|null, tanggal_masuk: string}  $data
     * @return Hasil<PenghuniKamar>
     */
    public function tempatkan(Kamar $kamar, array $data): Hasil
    {
        $siswa = User::query()->findOrFail($data['user_id']);

        if (! $siswa->is_active) {
            $status = $siswa->status_master !== null ? " ({$siswa->status_master->label()})" : '';
            throw ValidationException::withMessages(['user_id' => "{$siswa->name} tidak aktif{$status}, jadi tidak bisa ditempatkan."]);
        }

        $this->pastikanBisaDitempati($kamar, $siswa);

        if ($siswa->penempatanAktif()->exists()) {
            throw ValidationException::withMessages(['user_id' => "{$siswa->name} masih menghuni kamar lain. Gunakan fitur pindah kamar."]);
        }

        try {
            $penghuni = $kamar->penghuni()->create($data);
        } catch (UniqueConstraintViolationException) {
            // Dua petugas menempatkan siswa yang sama bersamaan; constraint penghuni_aktif menahan yang kedua.
            throw ValidationException::withMessages(['user_id' => "{$siswa->name} baru saja ditempatkan di kamar lain."]);
        }

        return new Hasil("{$siswa->name} ditempatkan di kamar {$kamar->nama}.", $penghuni->load('user', 'kamar.gedung'));
    }

    /**
     * Pindahkan penghuni aktif: penempatan lama ditutup, penempatan baru dibuat.
     *
     * @param  array{kamar_tujuan_id: int, tanggal: string, no_kasur?: string|null}  $data
     * @return Hasil<PenghuniKamar>
     */
    public function pindah(PenghuniKamar $penghuni, array $data): Hasil
    {
        $this->pastikanMasihAktif($penghuni);

        $tujuan = Kamar::query()->with('gedung')->findOrFail($data['kamar_tujuan_id']);
        $this->pastikanBisaDitempati($tujuan, $penghuni->user);

        $baru = DB::transaction(function () use ($penghuni, $tujuan, $data) {
            $penghuni->update([
                'tanggal_keluar' => $data['tanggal'],
                'alasan_keluar' => "Pindah ke {$tujuan->gedung->nama} · {$tujuan->nama}",
            ]);

            return $tujuan->penghuni()->create([
                'user_id' => $penghuni->user_id,
                'no_kasur' => $data['no_kasur'] ?? null,
                'tanggal_masuk' => $data['tanggal'],
            ]);
        });

        return new Hasil("{$penghuni->user->name} dipindahkan ke kamar {$tujuan->nama}.", $baru->load('user', 'kamar.gedung'));
    }

    /**
     * Akhiri penempatan (lulus, keluar asrama, dsb.).
     *
     * @param  array{tanggal_keluar: string, alasan_keluar: string}  $data
     * @return Hasil<PenghuniKamar>
     */
    public function keluar(PenghuniKamar $penghuni, array $data): Hasil
    {
        $this->pastikanMasihAktif($penghuni);

        $penghuni->update($data);

        return new Hasil(
            "{$penghuni->user->name} dikeluarkan dari kamar {$penghuni->kamar->nama}.",
            $penghuni->load('user', 'kamar.gedung'),
        );
    }

    private function pastikanMasihAktif(PenghuniKamar $penghuni): void
    {
        if ($penghuni->tanggal_keluar !== null) {
            throw ValidationException::withMessages(['penghuni' => 'Penempatan ini sudah berakhir.']);
        }
    }

    private function pastikanBisaDitempati(Kamar $kamar, User $siswa): void
    {
        $kamar->loadMissing('gedung');

        if (! $kamar->is_active || ! $kamar->gedung->is_active) {
            throw ValidationException::withMessages(['kamar' => "Kamar {$kamar->nama} sedang nonaktif."]);
        }

        if ($kamar->sisaTempat() <= 0) {
            throw ValidationException::withMessages(['kamar' => "Kamar {$kamar->nama} sudah penuh ({$kamar->kapasitas} orang)."]);
        }

        $peruntukan = $kamar->gedung->peruntukan;
        if ($peruntukan !== null && $siswa->jenis_kelamin !== null && $siswa->jenis_kelamin !== $peruntukan) {
            $label = $peruntukan === 'L' ? 'putra' : 'putri';
            throw ValidationException::withMessages(['user_id' => "{$kamar->gedung->nama} khusus asrama {$label}."]);
        }
    }
}
