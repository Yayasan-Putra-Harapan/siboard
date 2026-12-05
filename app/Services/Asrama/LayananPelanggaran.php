<?php

namespace App\Services\Asrama;

use App\Enums\StatusPembinaan;
use App\Enums\TingkatPelanggaran;
use App\Exceptions\AksiDitolak;
use App\Models\KategoriPelanggaran;
use App\Models\Pelanggaran;
use App\Models\User;
use App\Support\Hasil;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Kategori pelanggaran, pencatatan pelanggaran, dan tindak lanjut pembinaan.
 */
final class LayananPelanggaran
{
    /* ------------------------------------------------------------------ kategori */

    /** @return Collection<int, KategoriPelanggaran> */
    public function daftarKategori(): Collection
    {
        return KategoriPelanggaran::query()
            ->withCount('pelanggaran')
            ->orderByRaw("FIELD(tingkat, 'ringan', 'sedang', 'berat')")
            ->orderBy('nama')
            ->get();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return Hasil<KategoriPelanggaran>
     */
    public function simpanKategori(array $data): Hasil
    {
        $kategori = KategoriPelanggaran::query()->create($data);

        return new Hasil("Kategori \"{$kategori->nama}\" ditambahkan.", $kategori->loadCount('pelanggaran'));
    }

    /**
     * Mengubah poin tidak mengubah pelanggaran lama: poin disalin saat pelanggaran dicatat.
     *
     * @param  array<string, mixed>  $data
     * @return Hasil<KategoriPelanggaran>
     */
    public function perbaruiKategori(KategoriPelanggaran $kategori, array $data): Hasil
    {
        $kategori->update($data);

        return new Hasil("Kategori \"{$kategori->nama}\" diperbarui.", $kategori->loadCount('pelanggaran'));
    }

    /** @return Hasil<null> */
    public function hapusKategori(KategoriPelanggaran $kategori): Hasil
    {
        if ($kategori->pelanggaran()->exists()) {
            throw new AksiDitolak("Kategori \"{$kategori->nama}\" sudah dipakai. Nonaktifkan saja.");
        }

        $kategori->delete();

        return new Hasil("Kategori \"{$kategori->nama}\" dihapus.");
    }

    /* ------------------------------------------------------------------ pelanggaran */

    /**
     * @param  array{q?: string, tingkat?: string, status?: string, dari?: string, sampai?: string}  $filter
     * @return LengthAwarePaginator<int, Pelanggaran>
     */
    public function daftar(User $pengguna, array $filter, int $perHalaman = 15): LengthAwarePaginator
    {
        $q = trim($filter['q'] ?? '');
        $tingkat = $filter['tingkat'] ?? '';
        $status = $filter['status'] ?? '';
        $dari = $filter['dari'] ?? '';
        $sampai = $filter['sampai'] ?? '';

        return Pelanggaran::query()
            ->whereIn('siswa_id', $pengguna->siswaTerlihat()->select('users.id'))
            ->with(['siswa.penempatanAktif.kamar.gedung', 'kategori', 'pencatat:id,name'])
            ->when($q !== '', fn ($b) => $b->whereHas('siswa', fn ($s) => $s->where(fn ($w) => $w
                ->where('name', 'like', "%{$q}%")
                ->orWhere('nomor_induk', 'like', "%{$q}%"))))
            ->when(in_array($tingkat, TingkatPelanggaran::values(), true),
                fn ($b) => $b->whereHas('kategori', fn ($k) => $k->where('tingkat', $tingkat)))
            ->when(in_array($status, StatusPembinaan::values(), true), fn ($b) => $b->where('status_pembinaan', $status))
            ->when(self::tanggalValid($dari), fn ($b) => $b->whereDate('tanggal', '>=', $dari))
            ->when(self::tanggalValid($sampai), fn ($b) => $b->whereDate('tanggal', '<=', $sampai))
            ->orderByDesc('tanggal')
            ->orderByDesc('id')
            ->paginate(min(100, max(1, $perHalaman)))
            ->withQueryString();
    }

    /**
     * Lima siswa dengan total poin pelanggaran tertinggi di wilayah pengguna.
     *
     * @return list<array{id: int, name: string, nomor_induk: string|null, total_poin: int}>
     */
    public function poinTertinggi(User $pengguna): array
    {
        $siswa = $pengguna->siswaTerlihat()
            ->whereHas('pelanggaran')
            ->withSum('pelanggaran', 'poin')
            ->orderByDesc('pelanggaran_sum_poin')
            ->limit(5)
            ->get();

        $hasil = [];
        foreach ($siswa as $s) {
            $hasil[] = [
                'id' => $s->id,
                'name' => $s->name,
                'nomor_induk' => $s->nomor_induk,
                'total_poin' => (int) $s->getAttribute('pelanggaran_sum_poin'),
            ];
        }

        return $hasil;
    }

    /**
     * @param  array{siswa_id: int, kategori_pelanggaran_id: int, tanggal: string, deskripsi?: string|null}  $data
     * @return Hasil<Pelanggaran>
     */
    public function catat(User $pengguna, array $data): Hasil
    {
        $pengguna->pastikanBolehMelihatSiswa((int) $data['siswa_id']);
        $kategori = KategoriPelanggaran::query()->findOrFail($data['kategori_pelanggaran_id']);

        $pelanggaran = Pelanggaran::query()->create([
            ...$data,
            'poin' => $kategori->poin,
            'status_pembinaan' => StatusPembinaan::Belum,
            'dicatat_oleh' => $pengguna->id,
        ]);

        return new Hasil(
            "Pelanggaran {$pelanggaran->siswa->name} dicatat (+{$kategori->poin} poin).",
            $this->muat($pelanggaran),
        );
    }

    /**
     * Detail + riwayat pembinaan; siswa bisa membuka pelanggarannya sendiri.
     *
     * @return array{pelanggaran: Pelanggaran, total_poin_siswa: int, boleh_membina: bool}
     */
    public function detail(User $pengguna, Pelanggaran $pelanggaran): array
    {
        $pengguna->pastikanBolehMelihatSiswa($pelanggaran->siswa_id);

        return [
            'pelanggaran' => $this->muat($pelanggaran),
            'total_poin_siswa' => (int) $pelanggaran->siswa->pelanggaran()->sum('poin'),
            'boleh_membina' => $pengguna->role->petugasAsrama(),
        ];
    }

    /** @return Hasil<null> */
    public function hapus(Pelanggaran $pelanggaran): Hasil
    {
        $nama = $pelanggaran->siswa->name;
        $pelanggaran->delete();

        return new Hasil("Catatan pelanggaran {$nama} dihapus.");
    }

    /**
     * Tambah catatan tindakan pembinaan, sekaligus memperbarui status pembinaan pelanggaran.
     *
     * @param  array{tanggal: string, tindakan: string, catatan?: string|null, status_pembinaan: string}  $data
     * @return Hasil<Pelanggaran>
     */
    public function bina(User $pengguna, Pelanggaran $pelanggaran, array $data): Hasil
    {
        $pengguna->pastikanBolehMelihatSiswa($pelanggaran->siswa_id);

        DB::transaction(function () use ($pelanggaran, $data, $pengguna) {
            $pelanggaran->pembinaan()->create([
                'tanggal' => $data['tanggal'],
                'tindakan' => $data['tindakan'],
                'catatan' => $data['catatan'] ?? null,
                'ditangani_oleh' => $pengguna->id,
            ]);

            $pelanggaran->update(['status_pembinaan' => $data['status_pembinaan']]);
        });

        return new Hasil('Tindakan pembinaan dicatat.', $this->muat($pelanggaran));
    }

    public function muat(Pelanggaran $pelanggaran): Pelanggaran
    {
        return $pelanggaran->load(['siswa.penempatanAktif.kamar.gedung', 'kategori', 'pencatat:id,name', 'pembinaan.penangan:id,name']);
    }

    private static function tanggalValid(string $tanggal): bool
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal) === 1;
    }
}
