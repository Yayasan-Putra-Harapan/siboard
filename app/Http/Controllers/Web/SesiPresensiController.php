<?php

namespace App\Http\Controllers\Web;

use App\Http\Requests\Presensi\SesiPresensiRequest;
use App\Http\Resources\SesiPresensiResource;
use App\Models\SesiPresensi;
use App\Services\Presensi\LayananSesiPresensi;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/** Pengaturan sesi presensi (admin & pengelola): nama sesi, peserta, hari, jam, dan lokasi sah. */
class SesiPresensiController extends WebController
{
    public function __construct(private readonly LayananSesiPresensi $layanan) {}

    public function index(): Response
    {
        $sekarang = now();

        return Inertia::render('Presensi/Sesi', [
            'sesi' => SesiPresensiResource::collection($this->layanan->daftar()),
            'opsiGedung' => fn () => $this->layanan->opsiGedung(),
            // Jam server (zona sekolah) yang menjadi acuan buka/tutup sesi, bukan jam perangkat.
            'sekarang' => [
                'iso' => $sekarang->toIso8601String(),
                // Bahasa nama hari/bulan mengikuti APP_LOCALE (id).
                'label' => $sekarang->translatedFormat('l, j F Y').' · '.$sekarang->format('H.i T'),
            ],
        ]);
    }

    public function store(SesiPresensiRequest $request): RedirectResponse
    {
        return $this->berhasil($this->layanan->simpan($request->validated()));
    }

    public function update(SesiPresensiRequest $request, SesiPresensi $sesi): RedirectResponse
    {
        return $this->berhasil($this->layanan->perbarui($sesi, $request->validated()));
    }

    public function destroy(SesiPresensi $sesi): RedirectResponse
    {
        return $this->berhasil($this->layanan->hapus($sesi));
    }
}
