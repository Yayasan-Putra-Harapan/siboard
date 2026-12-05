<?php

namespace App\Services\Asrama;

use App\Enums\JenisIzin;
use App\Enums\StatusIzin;
use App\Enums\StatusKesehatan;
use App\Models\CatatanKesehatan;
use App\Models\Izin;
use App\Models\User;
use App\Support\Hasil;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class LayananKesehatan
{
    /**
     * `status`: aktif = belum sembuh (bawaan) | semua | observasi | istirahat | dirujuk | sembuh.
     *
     * @return LengthAwarePaginator<int, CatatanKesehatan>
     */
    public function daftar(User $pengguna, string $q = '', string $status = 'aktif', int $perHalaman = 15): LengthAwarePaginator
    {
        $q = trim($q);
        $status = $status === '' ? 'aktif' : $status;

        return CatatanKesehatan::query()
            ->whereIn('siswa_id', $pengguna->siswaTerlihat()->select('users.id'))
            ->with(['siswa.penempatanAktif.kamar.gedung', 'pencatat:id,name', 'izinSakit'])
            ->when($status === 'aktif', fn ($b) => $b->where('status', '!=', StatusKesehatan::Sembuh))
            ->when(in_array($status, StatusKesehatan::values(), true), fn ($b) => $b->where('status', $status))
            ->when($q !== '', fn ($b) => $b->whereHas('siswa', fn ($s) => $s->where(fn ($w) => $w
                ->where('name', 'like', "%{$q}%")
                ->orWhere('nomor_induk', 'like', "%{$q}%"))))
            ->orderByDesc('tanggal')
            ->paginate(min(100, max(1, $perHalaman)))
            ->withQueryString();
    }

    /**
     * @param  array<string, mixed>  $data  hasil KesehatanRequest
     * @return Hasil<CatatanKesehatan>
     */
    public function catat(User $pengguna, array $data): Hasil
    {
        $pengguna->pastikanBolehMelihatSiswa((int) $data['siswa_id']);

        $catatan = DB::transaction(function () use ($pengguna, $data) {
            $catatan = CatatanKesehatan::query()->create([...Arr::except($data, 'izin_sakit_sampai'), 'dicatat_oleh' => $pengguna->id]);
            $this->sesuaikanIzinSakit($pengguna, $catatan, $data['izin_sakit_sampai'] ?? null);

            return $catatan;
        });

        return new Hasil($this->pesan('Catatan kesehatan disimpan.', $catatan), $this->muat($catatan));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return Hasil<CatatanKesehatan>
     */
    public function perbarui(User $pengguna, CatatanKesehatan $catatan, array $data): Hasil
    {
        $pengguna->pastikanBolehMelihatSiswa($catatan->siswa_id);
        $pengguna->pastikanBolehMelihatSiswa((int) $data['siswa_id']);

        DB::transaction(function () use ($pengguna, $catatan, $data) {
            $catatan->update(Arr::except($data, 'izin_sakit_sampai'));
            $this->sesuaikanIzinSakit($pengguna, $catatan, $data['izin_sakit_sampai'] ?? null);
        });

        return new Hasil($this->pesan('Catatan kesehatan diperbarui.', $catatan), $this->muat($catatan));
    }

    /**
     * Izin sakit dari catatan kesehatan (PLAN 4.14 d.3): langsung disetujui, sehingga semua sesi di
     * rentangnya otomatis "sakit". Catatan diubah ke sembuh → izinnya selesai (kembali) saat itu.
     * Tanggal sampai dikosongkan → izin dibiarkan apa adanya.
     */
    private function sesuaikanIzinSakit(User $petugas, CatatanKesehatan $catatan, mixed $sampai): void
    {
        $izin = $catatan->izinSakit()->first();
        $berjalan = $izin !== null && $izin->status === StatusIzin::Disetujui;

        if ($catatan->status === StatusKesehatan::Sembuh) {
            if ($berjalan) {
                $izin->update(['status' => StatusIzin::Kembali, 'kembali_at' => now()->max($izin->mulai)]);
            }

            return;
        }

        if (! is_string($sampai) || $sampai === '') {
            return;
        }

        if ($berjalan) {
            $izin->update(['rencana_kembali' => $sampai]);

            return;
        }

        $lain = Izin::query()
            ->where('siswa_id', $catatan->siswa_id)
            ->whereIn('status', [StatusIzin::Diajukan->value, ...StatusIzin::nilaiAktif()])
            ->first();
        if ($lain !== null) {
            throw ValidationException::withMessages([
                'izin_sakit_sampai' => "Siswa masih punya {$lain->jenis->label()} yang {$lain->status->label()}. Proses dulu izin itu di menu Perizinan.",
            ]);
        }

        Izin::query()->create([
            'siswa_id' => $catatan->siswa_id,
            'jenis' => JenisIzin::Sakit,
            'alasan' => Str::limit($catatan->keluhan, 990),
            'tujuan' => $catatan->status === StatusKesehatan::Dirujuk ? 'Rujukan' : 'Istirahat di asrama',
            'mulai' => $catatan->tanggal,
            'rencana_kembali' => $sampai,
            'status' => StatusIzin::Disetujui,
            'diajukan_oleh' => $petugas->id,
            'diproses_oleh' => $petugas->id,
            'diproses_at' => now(),
            'catatan_petugas' => 'Diberikan dari catatan kesehatan.',
            'catatan_kesehatan_id' => $catatan->id,
        ]);
    }

    private function pesan(string $dasar, CatatanKesehatan $catatan): string
    {
        $izin = $catatan->izinSakit()->first();

        return match (true) {
            $izin === null => $dasar,
            $izin->status === StatusIzin::Disetujui => "{$dasar} Izin sakit berlaku sampai {$izin->rencana_kembali->translatedFormat('j M H.i')}.",
            default => "{$dasar} Izin sakit ditandai selesai.",
        };
    }

    public function muat(CatatanKesehatan $catatan): CatatanKesehatan
    {
        return $catatan->load(['siswa.penempatanAktif.kamar.gedung', 'pencatat:id,name', 'izinSakit']);
    }
}
