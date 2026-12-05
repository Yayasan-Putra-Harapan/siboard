<?php

namespace App\Http\Controllers\Web;

use App\Http\Requests\Presensi\HariLiburRequest;
use App\Http\Requests\Presensi\KoreksiKehadiranRequest;
use App\Http\Resources\HariLiburResource;
use App\Models\HariLibur;
use App\Models\KoreksiKehadiran;
use App\Services\Presensi\LayananHariLibur;
use App\Services\Presensi\LayananKoreksi;
use App\Services\Presensi\PantauPresensi;
use App\Services\Presensi\RekapKehadiran;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Operasional presensi petugas: pantau sesi, koreksi manual, rekap (+ CSV), dan hari libur. */
class PantauPresensiController extends WebController
{
    public function pantau(Request $request, PantauPresensi $pantau): Response
    {
        $sesi = $request->integer('sesi');

        return Inertia::render('Presensi/Pantau', [
            'pantau' => $pantau->data($this->pengguna($request), $request->string('tanggal')->toString(), $sesi > 0 ? $sesi : null),
        ]);
    }

    public function koreksi(KoreksiKehadiranRequest $request, LayananKoreksi $layanan): RedirectResponse
    {
        return $this->berhasil($layanan->simpan($this->pengguna($request), $request->validated()));
    }

    public function hapusKoreksi(Request $request, KoreksiKehadiran $koreksi, LayananKoreksi $layanan): RedirectResponse
    {
        return $this->berhasil($layanan->hapus($this->pengguna($request), $koreksi));
    }

    public function rekap(Request $request, RekapKehadiran $rekap): Response
    {
        return Inertia::render('Presensi/Rekap', [
            'rekap' => $rekap->data($this->pengguna($request), $request->query()),
        ]);
    }

    public function ekspor(Request $request, RekapKehadiran $rekap): StreamedResponse
    {
        $data = $rekap->data($this->pengguna($request), $request->query());
        $nama = "rekap-presensi-siswa-{$data['filter']['dari']}-{$data['filter']['sampai']}.csv";

        return response()->streamDownload(function () use ($data) {
            $keluaran = fopen('php://output', 'w');
            if ($keluaran === false) {
                return;
            }
            fwrite($keluaran, "\xEF\xBB\xBF"); // BOM agar Excel membaca UTF-8
            foreach (RekapKehadiran::barisCsv($data) as $baris) {
                fputcsv($keluaran, $baris, ';', '"', '');
            }
            fclose($keluaran);
        }, $nama, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /* ------------------------------------------------------------------ hari libur (admin & pengelola) */

    public function hariLibur(LayananHariLibur $layanan): Response
    {
        return Inertia::render('Presensi/HariLibur', [
            'libur' => HariLiburResource::collection($layanan->daftar()),
        ]);
    }

    public function simpanLibur(HariLiburRequest $request, LayananHariLibur $layanan): RedirectResponse
    {
        return $this->berhasil($layanan->simpan($request->validated()));
    }

    public function perbaruiLibur(HariLiburRequest $request, HariLibur $libur, LayananHariLibur $layanan): RedirectResponse
    {
        return $this->berhasil($layanan->perbarui($libur, $request->validated()));
    }

    public function hapusLibur(HariLibur $libur, LayananHariLibur $layanan): RedirectResponse
    {
        return $this->berhasil($layanan->hapus($libur));
    }
}
