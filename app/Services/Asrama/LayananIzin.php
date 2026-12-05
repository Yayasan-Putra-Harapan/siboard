<?php

namespace App\Services\Asrama;

use App\Enums\JenisIzin;
use App\Enums\StatusIzin;
use App\Exceptions\AksiDitolak;
use App\Models\Izin;
use App\Models\User;
use App\Support\Hasil;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Perizinan siswa. Petugas melihat izin siswa binaannya; siswa melihat izinnya sendiri.
 * Transisi status ada di AlurIzin.
 */
final class LayananIzin
{
    public const TAB = ['menunggu', 'aktif', 'terlambat', 'riwayat', 'semua'];

    /** Disk privat: foto bukti (mis. surat dokter) tidak boleh bisa dibuka lewat URL publik. */
    public const DISK_BUKTI = 'local';

    private const FOLDER_BUKTI = 'izin-bukti';

    public function __construct(private readonly AlurIzin $alur) {}

    /**
     * @return array{izin: LengthAwarePaginator<int, Izin>, jumlah: array<string, int>}
     */
    public function daftar(User $pengguna, string $tab, string $q = '', int $perHalaman = 15): array
    {
        $tab = in_array($tab, self::TAB, true) ? $tab : 'menunggu';
        $q = trim($q);
        $dasar = fn () => Izin::query()->whereIn('siswa_id', $pengguna->siswaTerlihat()->select('users.id'));

        $izin = $this->terapkanTab($dasar(), $tab)
            ->with(['siswa.penempatanAktif.kamar.gedung', 'pengaju:id,name', 'pemroses:id,name'])
            ->when($q !== '', fn ($b) => $b->whereHas('siswa', fn ($s) => $s->where(fn ($w) => $w
                ->where('name', 'like', "%{$q}%")
                ->orWhere('nomor_induk', 'like', "%{$q}%"))))
            // diajukan paling atas (perlu diproses), lalu sedang keluar, lalu disetujui, sisanya terbaru dulu
            ->orderByRaw("FIELD(status, 'disetujui', 'keluar', 'diajukan') DESC")
            ->orderByDesc('mulai')
            ->paginate(min(100, max(1, $perHalaman)))
            ->withQueryString();

        $jumlah = [];
        foreach (self::TAB as $t) {
            $jumlah[$t] = $this->terapkanTab($dasar(), $t)->count();
        }

        return ['izin' => $izin, 'jumlah' => $jumlah];
    }

    /**
     * Petugas mencatat izin untuk siswa binaan (langsung disetujui); siswa mengajukan untuk dirinya.
     *
     * @param  array<string, mixed>  $data  hasil IzinRequest
     * @return Hasil<Izin>
     */
    public function ajukan(User $pengguna, array $data): Hasil
    {
        $petugas = $pengguna->role->petugasAsrama();
        $siswaId = $petugas ? (int) $data['siswa_id'] : $pengguna->id;

        if ($petugas) {
            $pengguna->pastikanBolehMelihatSiswa($siswaId);
        }

        $belumSelesai = Izin::query()
            ->where('siswa_id', $siswaId)
            ->whereIn('status', [StatusIzin::Diajukan->value, ...StatusIzin::nilaiAktif()])
            ->exists();

        if ($belumSelesai) {
            throw ValidationException::withMessages([
                $petugas ? 'siswa_id' : 'jenis' => 'Masih ada izin yang belum selesai. Selesaikan atau batalkan dulu izin tersebut.',
            ]);
        }

        /** @var UploadedFile $bukti */
        $bukti = $data['bukti'];
        $path = $this->simpanBukti($bukti);

        try {
            // Izin yang dicatat langsung oleh petugas dianggap sudah disetujui.
            $izin = Izin::query()->create([
                ...Arr::except($data, ['siswa_id', 'bukti']),
                'bukti_path' => $path,
                'siswa_id' => $siswaId,
                'status' => $petugas ? StatusIzin::Disetujui : StatusIzin::Diajukan,
                'diajukan_oleh' => $pengguna->id,
                'diproses_oleh' => $petugas ? $pengguna->id : null,
                'diproses_at' => $petugas ? now() : null,
            ]);
        } catch (Throwable $e) {
            Storage::disk(self::DISK_BUKTI)->delete($path);

            throw $e;
        }

        return new Hasil(
            $petugas ? 'Izin dicatat dan langsung disetujui.' : 'Pengajuan izin terkirim. Tunggu persetujuan musyrif/pengelola.',
            $this->muat($izin),
        );
    }

    /**
     * Aksi: setujui | tolak | batalkan | keluar | kembali.
     *
     * @return Hasil<Izin>
     */
    public function proses(User $pengguna, Izin $izin, string $aksi, ?string $catatan = null): Hasil
    {
        $this->pastikanBolehMengakses($pengguna, $izin);

        $this->alur->jalankan($izin, $pengguna, $aksi, $catatan);

        return new Hasil("Izin {$izin->siswa->name} ".AlurIzin::labelAksi($aksi).'.', $this->muat($izin));
    }

    /**
     * Dispensasi massal untuk kegiatan resmi: satu izin "dispensasi" (langsung disetujui) per siswa,
     * berbagi satu foto surat tugas dan satu kode kelompok. Siswa yang masih punya izin belum
     * selesai dilewati dan disebut di pesan.
     *
     * @param  array<string, mixed>  $data  hasil DispensasiRequest
     * @return Hasil<non-empty-list<Izin>>
     */
    public function dispensasi(User $petugas, array $data): Hasil
    {
        /** @var list<int> $id */
        $id = array_values(array_unique(array_map('intval', (array) $data['siswa_ids'])));

        $terlihat = $petugas->siswaTerlihat()->whereKey($id)->pluck('users.id')->all();
        if (count($terlihat) !== count($id)) {
            throw AksiDitolak::terlarang('Sebagian siswa yang dipilih di luar wilayah binaan Anda.');
        }

        $sibuk = Izin::query()
            ->whereIn('siswa_id', $id)
            ->whereIn('status', [StatusIzin::Diajukan->value, ...StatusIzin::nilaiAktif()])
            ->with('siswa:id,name')
            ->get()
            ->unique('siswa_id');
        $ikut = array_values(array_diff($id, $sibuk->pluck('siswa_id')->all()));

        if ($ikut === []) {
            throw ValidationException::withMessages([
                'siswa_ids' => 'Semua siswa yang dipilih masih punya izin yang belum selesai.',
            ]);
        }

        /** @var UploadedFile $bukti */
        $bukti = $data['bukti'];
        $path = $this->simpanBukti($bukti);
        $kelompok = (string) Str::uuid();
        $sekarang = now();

        try {
            $izin = DB::transaction(fn () => array_map(fn (int $siswa) => Izin::query()->create([
                'siswa_id' => $siswa,
                'jenis' => JenisIzin::Dispensasi,
                'alasan' => $data['alasan'],
                'tujuan' => $data['tujuan'],
                'mulai' => $data['mulai'],
                'rencana_kembali' => $data['rencana_kembali'],
                // Foto dipakai bersama; izin yang sudah disetujui tidak bisa diubah, jadi aman.
                'bukti_path' => $path,
                'kelompok' => $kelompok,
                'status' => StatusIzin::Disetujui,
                'diajukan_oleh' => $petugas->id,
                'diproses_oleh' => $petugas->id,
                'diproses_at' => $sekarang,
            ]), $ikut));
        } catch (Throwable $e) {
            Storage::disk(self::DISK_BUKTI)->delete($path);

            throw $e;
        }

        $pesan = "Dispensasi \"{$data['alasan']}\" dicatat untuk ".count($ikut).' siswa.';
        if ($sibuk->isNotEmpty()) {
            $pesan .= ' Dilewati karena masih punya izin berjalan: '.$sibuk->map(fn (Izin $i) => $i->siswa->name)->implode(', ').'.';
        }

        return new Hasil($pesan, $izin);
    }

    /**
     * Ubah isi izin selama masih menunggu persetujuan (siswa pemilik atau petugas pembinanya).
     * Setelah disetujui tidak bisa diubah: yang disetujui petugas adalah isi yang ia lihat, dan
     * jam izin menentukan status presensi.
     *
     * @param  array<string, mixed>  $data  hasil IzinUbahRequest
     * @return Hasil<Izin>
     */
    public function ubah(User $pengguna, Izin $izin, array $data): Hasil
    {
        $this->pastikanBolehMengakses($pengguna, $izin);

        $bukti = $data['bukti'] ?? null;
        $baru = $bukti instanceof UploadedFile ? $this->simpanBukti($bukti) : null;

        try {
            $lama = DB::transaction(function () use ($izin, $data, $baru) {
                // Dikunci: petugas bisa menyetujui tepat saat siswa sedang menyimpan perubahan.
                $terkini = Izin::query()->lockForUpdate()->findOrFail($izin->id);

                if ($terkini->status !== StatusIzin::Diajukan) {
                    throw new AksiDitolak("Izin tidak bisa diubah karena sudah berstatus {$terkini->status->label()}.");
                }

                $lama = $terkini->bukti_path;
                $terkini->update([
                    ...Arr::except($data, 'bukti'),
                    'penjemput' => $data['jenis'] === JenisIzin::Pulang->value ? ($data['penjemput'] ?? null) : null,
                    ...($baru === null ? [] : ['bukti_path' => $baru]),
                ]);

                return $lama;
            });
        } catch (Throwable $e) {
            if ($baru !== null) {
                Storage::disk(self::DISK_BUKTI)->delete($baru);
            }

            throw $e;
        }

        if ($baru !== null && $lama !== null) {
            Storage::disk(self::DISK_BUKTI)->delete($lama);
        }

        return new Hasil('Perubahan izin disimpan.', $this->muat($izin->refresh()));
    }

    /** Path foto bukti di disk privat, setelah memeriksa hak akses. */
    public function pathBukti(User $pengguna, Izin $izin): string
    {
        $this->pastikanBolehMengakses($pengguna, $izin);

        $path = $izin->bukti_path;
        abort_if($path === null || ! Storage::disk(self::DISK_BUKTI)->exists($path), 404, 'Foto bukti tidak ditemukan.');

        return $path;
    }

    private function pastikanBolehMengakses(User $pengguna, Izin $izin): void
    {
        if ($pengguna->id !== $izin->siswa_id) {
            $pengguna->pastikanBolehMelihatSiswa($izin->siswa_id);
        }
    }

    private function simpanBukti(UploadedFile $bukti): string
    {
        $path = $bukti->store(self::FOLDER_BUKTI.'/'.now()->format('Y/m'), self::DISK_BUKTI);

        if (! is_string($path)) {
            throw new AksiDitolak('Foto bukti gagal disimpan. Coba lagi.', 500);
        }

        return $path;
    }

    public function muat(Izin $izin): Izin
    {
        return $izin->load(['siswa.penempatanAktif.kamar.gedung', 'pengaju:id,name', 'pemroses:id,name']);
    }

    /**
     * Dipakai dasbor: jumlah izin per kondisi untuk siswa yang terlihat oleh petugas.
     *
     * @return array{menunggu: int, sedangKeluar: int, terlambat: int}
     */
    public function ringkasan(User $pengguna): array
    {
        $dasar = fn () => Izin::query()->whereIn('siswa_id', $pengguna->siswaTerlihat()->select('users.id'));

        return [
            'menunggu' => $dasar()->where('status', StatusIzin::Diajukan)->count(),
            'sedangKeluar' => $dasar()->where('status', StatusIzin::Keluar)->count(),
            'terlambat' => $dasar()->where('status', StatusIzin::Keluar)->where('rencana_kembali', '<', now())->count(),
        ];
    }

    /**
     * @param  Builder<Izin>  $query
     * @return Builder<Izin>
     */
    private function terapkanTab(Builder $query, string $tab): Builder
    {
        return match ($tab) {
            'menunggu' => $query->where('status', StatusIzin::Diajukan),
            'aktif' => $query->whereIn('status', StatusIzin::nilaiAktif()),
            'terlambat' => $query->where('status', StatusIzin::Keluar)->where('rencana_kembali', '<', now()),
            'riwayat' => $query->whereIn('status', [StatusIzin::Kembali->value, StatusIzin::Ditolak->value, StatusIzin::Dibatalkan->value]),
            default => $query,
        };
    }
}
