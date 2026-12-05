<?php

namespace App\Http\Controllers\Web;

use App\Http\Requests\Asrama\CatatanAksiRequest;
use App\Http\Requests\Asrama\DispensasiRequest;
use App\Http\Requests\Asrama\IzinRequest;
use App\Http\Requests\Asrama\IzinUbahRequest;
use App\Http\Resources\IzinResource;
use App\Models\Izin;
use App\Services\Asrama\LayananIzin;
use App\Services\LayananOpsi;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Perizinan. Petugas memproses izin siswa binaan; siswa mengajukan & melihat izinnya sendiri. */
class IzinController extends WebController
{
    public function __construct(private readonly LayananIzin $layanan) {}

    /** Query URL: tab, q, page. */
    public function index(Request $request, LayananOpsi $opsi): Response
    {
        $user = $this->pengguna($request);
        $hasil = $this->layanan->daftar($user, $request->string('tab')->value(), $request->string('q')->value());

        return Inertia::render('Asrama/Izin', [
            'izin' => IzinResource::collection($hasil['izin'])->additional(['jumlah' => $hasil['jumlah']]),
            'opsiSiswa' => fn () => $user->role->petugasAsrama() ? $opsi->siswa($user) : [],
        ]);
    }

    public function store(IzinRequest $request): RedirectResponse
    {
        return $this->berhasil($this->layanan->ajukan($this->pengguna($request), $request->validated()));
    }

    public function proses(CatatanAksiRequest $request, Izin $izin, string $aksi): RedirectResponse
    {
        return $this->berhasil($this->layanan->proses($this->pengguna($request), $izin, $aksi, $request->catatan()));
    }

    /** Foto bukti (disk privat): hanya siswa pemilik dan petugas yang boleh melihat siswanya. */
    public function bukti(Request $request, Izin $izin): StreamedResponse
    {
        $path = $this->layanan->pathBukti($this->pengguna($request), $izin);

        return Storage::disk(LayananIzin::DISK_BUKTI)->response($path, null, [
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** Ubah izin yang masih menunggu persetujuan. POST (bukan PUT) karena membawa file. */
    public function update(IzinUbahRequest $request, Izin $izin): RedirectResponse
    {
        return $this->berhasil($this->layanan->ubah($this->pengguna($request), $izin, $request->validated()));
    }

    /** Dispensasi massal (petugas): kegiatan resmi untuk banyak siswa sekaligus. */
    public function dispensasi(DispensasiRequest $request): RedirectResponse
    {
        return $this->berhasil($this->layanan->dispensasi($this->pengguna($request), $request->validated()));
    }
}
