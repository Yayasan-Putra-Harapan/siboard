<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Presensi\PresensiRequest;
use App\Http\Resources\PresensiResource;
use App\Services\Presensi\LayananPresensi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Presensi mandiri untuk aplikasi mobile (siswa, guru, karyawan). Logika sama dengan web. */
class PresensiApiController extends ApiController
{
    public function __construct(private readonly LayananPresensi $layanan) {}

    /**
     * Sesi wajib hari ini: keadaan jendela (`belum_dibuka`/`dibuka`/`ditutup`), status kehadiran,
     * presensi yang sudah tercatat, izin terkait, dan poligon area sah untuk peta.
     */
    public function hariIni(Request $request): JsonResponse
    {
        $sekarang = now();

        return response()->json([
            'data' => $this->layanan->hariIni($this->pengguna($request), $sekarang),
            'meta' => [
                'tanggal' => $sekarang->format('Y-m-d'),
                'sekarang' => $sekarang->toIso8601String(),
                'zona_waktu' => $sekarang->getTimezone()->getName(),
                'akurasi_maks_meter' => config('presensi.akurasi_maks_meter'),
            ],
        ]);
    }

    /** Kirim presensi GPS. 201 tercatat; 403/409/422 ditolak dengan `message`. */
    public function store(PresensiRequest $request): JsonResponse
    {
        $hasil = $this->layanan->catat($this->pengguna($request), $request->validated(), $request->userAgent());

        return $this->pesan($hasil->pesan, new PresensiResource($hasil->data), 201);
    }

    /** Riwayat satu bulan: `?bulan=YYYY-MM` (bawaan bulan ini). */
    public function riwayat(Request $request): JsonResponse
    {
        $bulan = $request->string('bulan')->toString();

        return response()->json(['data' => $this->layanan->riwayat($this->pengguna($request), $bulan !== '' ? $bulan : null)]);
    }
}
