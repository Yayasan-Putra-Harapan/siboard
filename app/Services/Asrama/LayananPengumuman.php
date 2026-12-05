<?php

namespace App\Services\Asrama;

use App\Models\Pengumuman;
use App\Models\User;
use App\Support\Hasil;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/** Kelola pengumuman (termasuk draf). Pengumuman untuk pengguna tampil di dasbor. */
final class LayananPengumuman
{
    /** @return LengthAwarePaginator<int, Pengumuman> */
    public function daftar(int $perHalaman = 15): LengthAwarePaginator
    {
        return Pengumuman::query()
            ->with('penulis:id,name')
            ->orderByRaw('terbit_at IS NULL DESC')
            ->orderByDesc('disematkan')
            ->orderByDesc('terbit_at')
            ->paginate(min(100, max(1, $perHalaman)))
            ->withQueryString();
    }

    /**
     * @param  array<string, mixed>  $data  hasil PengumumanRequest
     * @return Hasil<Pengumuman>
     */
    public function simpan(User $penulis, array $data): Hasil
    {
        $pengumuman = Pengumuman::query()->create([...$this->normalisasi($data), 'penulis_id' => $penulis->id]);

        return new Hasil(
            $pengumuman->terbit_at === null ? 'Draf pengumuman disimpan.' : 'Pengumuman diterbitkan.',
            $pengumuman->load('penulis:id,name'),
        );
    }

    /**
     * @param  array<string, mixed>  $data
     * @return Hasil<Pengumuman>
     */
    public function perbarui(Pengumuman $pengumuman, array $data): Hasil
    {
        $pengumuman->update($this->normalisasi($data, $pengumuman));

        return new Hasil('Pengumuman diperbarui.', $pengumuman->load('penulis:id,name'));
    }

    /** @return Hasil<null> */
    public function hapus(Pengumuman $pengumuman): Hasil
    {
        $pengumuman->delete();

        return new Hasil('Pengumuman dihapus.');
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalisasi(array $data, ?Pengumuman $lama = null): array
    {
        /** @var list<string> $target */
        $target = is_array($data['target_role'] ?? null) ? $data['target_role'] : [];

        return [
            'judul' => $data['judul'],
            'isi' => $data['isi'],
            'target_role' => array_values(array_unique($target)),
            'disematkan' => (bool) $data['disematkan'],
            // Waktu terbit asli dipertahankan saat pengumuman yang sudah terbit diedit.
            'terbit_at' => $data['terbitkan'] ? ($lama->terbit_at ?? now()) : null,
        ];
    }
}
