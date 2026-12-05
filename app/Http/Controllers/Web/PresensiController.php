<?php

namespace App\Http\Controllers\Web;

use App\Enums\KategoriPresensi;
use App\Http\Requests\Presensi\PresensiRequest;
use App\Services\Presensi\JadwalSesi;
use App\Services\Presensi\LayananPresensi;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Presensi mandiri (siswa, guru, karyawan): kartu sesi hari ini, kirim presensi GPS, riwayat bulanan. */
class PresensiController extends WebController
{
    public function __construct(private readonly LayananPresensi $layanan) {}

    public function index(Request $request, JadwalSesi $jadwal): Response
    {
        $pengguna = $this->pengguna($request);
        $sekarang = now();
        $bulan = $request->string('bulan')->toString();
        $siswa = $pengguna->kategori === KategoriPresensi::Siswa;

        return Inertia::render('Presensi/Index', [
            'sesi' => $this->layanan->hariIni($pengguna, $sekarang),
            // Jam server: acuan buka/tutup sesi & tepat waktu, bukan jam HP.
            'sekarang' => [
                'iso' => $sekarang->toIso8601String(),
                'label' => $sekarang->translatedFormat('l, j F Y').' · '.$sekarang->format('H.i T'),
            ],
            'riwayat' => fn () => $this->layanan->riwayat($pengguna, $bulan !== '' ? $bulan : null, $sekarang),
            'peta' => config('asrama.peta'),
            'akurasiMaks' => config('presensi.akurasi_maks_meter'),
            // "Tidak bisa hadir?" membuat pengajuan izin, yang hanya ada untuk siswa asrama.
            'bisaIzin' => $siswa,
            'belumDitempatkan' => $siswa && ! $pengguna->penempatanAktif()->exists(),
            'libur' => $jadwal->liburPengguna($pengguna, $sekarang),
        ]);
    }

    public function store(PresensiRequest $request): RedirectResponse
    {
        return $this->berhasil($this->layanan->catat($this->pengguna($request), $request->validated(), $request->userAgent()));
    }
}
