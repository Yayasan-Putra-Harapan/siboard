<?php

namespace App\Services\Asrama;

use App\Enums\StatusKunjungan;
use App\Models\Kunjungan;
use App\Models\User;
use App\Support\Hasil;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

/** Kunjungan orang tua/wali: dijadwalkan -> berlangsung (check-in) -> selesai (check-out), atau batal. */
final class LayananKunjungan
{
    public const TAB = ['hari-ini', 'mendatang', 'berlangsung', 'riwayat'];

    public const AKSI = ['check-in', 'check-out', 'batal'];

    /**
     * @return array{kunjungan: LengthAwarePaginator<int, Kunjungan>, jumlah: array<string, int>}
     */
    public function daftar(User $pengguna, string $tab, string $q = '', int $perHalaman = 15): array
    {
        $tab = in_array($tab, self::TAB, true) ? $tab : 'hari-ini';
        $q = trim($q);
        $dasar = fn () => Kunjungan::query()->whereIn('siswa_id', $pengguna->siswaTerlihat()->select('users.id'));

        $kunjungan = $this->terapkanTab($dasar(), $tab)
            ->with(['siswa.penempatanAktif.kamar.gedung', 'pencatat:id,name'])
            ->when($q !== '', fn ($b) => $b->where(fn ($w) => $w
                ->where('nama_pengunjung', 'like', "%{$q}%")
                ->orWhereHas('siswa', fn ($s) => $s->where('name', 'like', "%{$q}%"))))
            ->orderBy('jadwal', $tab === 'riwayat' ? 'desc' : 'asc')
            ->paginate(min(100, max(1, $perHalaman)))
            ->withQueryString();

        $jumlah = [];
        foreach (self::TAB as $t) {
            $jumlah[$t] = $this->terapkanTab($dasar(), $t)->count();
        }

        return ['kunjungan' => $kunjungan, 'jumlah' => $jumlah];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return Hasil<Kunjungan>
     */
    public function jadwalkan(User $pengguna, array $data): Hasil
    {
        $pengguna->pastikanBolehMelihatSiswa((int) $data['siswa_id']);

        $kunjungan = Kunjungan::query()->create([
            ...$data,
            'status' => StatusKunjungan::Dijadwalkan,
            'dicatat_oleh' => $pengguna->id,
        ]);

        return new Hasil("Kunjungan {$kunjungan->nama_pengunjung} dijadwalkan.", $this->muat($kunjungan));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return Hasil<Kunjungan>
     */
    public function perbarui(User $pengguna, Kunjungan $kunjungan, array $data): Hasil
    {
        $pengguna->pastikanBolehMelihatSiswa($kunjungan->siswa_id);

        if ($kunjungan->status !== StatusKunjungan::Dijadwalkan) {
            throw ValidationException::withMessages(['jadwal' => 'Hanya kunjungan yang masih dijadwalkan yang bisa diubah.']);
        }

        $pengguna->pastikanBolehMelihatSiswa((int) $data['siswa_id']);
        $kunjungan->update($data);

        return new Hasil('Jadwal kunjungan diperbarui.', $this->muat($kunjungan));
    }

    /** @return Hasil<Kunjungan> */
    public function proses(User $pengguna, Kunjungan $kunjungan, string $aksi): Hasil
    {
        $pengguna->pastikanBolehMelihatSiswa($kunjungan->siswa_id);

        [$dari, $perubahan, $pesan] = match ($aksi) {
            'check-in' => [StatusKunjungan::Dijadwalkan, ['status' => StatusKunjungan::Berlangsung, 'check_in_at' => now()], 'Pengunjung check-in.'],
            'check-out' => [StatusKunjungan::Berlangsung, ['status' => StatusKunjungan::Selesai, 'check_out_at' => now()], 'Kunjungan selesai.'],
            'batal' => [StatusKunjungan::Dijadwalkan, ['status' => StatusKunjungan::Batal], 'Kunjungan dibatalkan.'],
            default => abort(404),
        };

        if ($kunjungan->status !== $dari) {
            throw ValidationException::withMessages(['aksi' => "Kunjungan berstatus \"{$kunjungan->status->label()}\" tidak bisa di-{$aksi}."]);
        }

        $kunjungan->update($perubahan);

        return new Hasil($pesan, $this->muat($kunjungan));
    }

    public function muat(Kunjungan $kunjungan): Kunjungan
    {
        return $kunjungan->load(['siswa.penempatanAktif.kamar.gedung', 'pencatat:id,name']);
    }

    /**
     * @param  Builder<Kunjungan>  $query
     * @return Builder<Kunjungan>
     */
    private function terapkanTab(Builder $query, string $tab): Builder
    {
        return match ($tab) {
            'hari-ini' => $query->whereDate('jadwal', today())->whereIn('status', [StatusKunjungan::Dijadwalkan->value, StatusKunjungan::Berlangsung->value]),
            'mendatang' => $query->whereDate('jadwal', '>', today())->where('status', StatusKunjungan::Dijadwalkan),
            'berlangsung' => $query->where('status', StatusKunjungan::Berlangsung),
            default => $query->whereIn('status', [StatusKunjungan::Selesai->value, StatusKunjungan::Batal->value]),
        };
    }
}
