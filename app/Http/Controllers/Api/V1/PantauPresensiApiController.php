<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Presensi\HariLiburRequest;
use App\Http\Requests\Presensi\KoreksiKehadiranRequest;
use App\Http\Resources\HariLiburResource;
use App\Models\HariLibur;
use App\Models\KoreksiKehadiran;
use App\Services\Presensi\LayananHariLibur;
use App\Services\Presensi\LayananKoreksi;
use App\Services\Presensi\PantauPresensi;
use App\Services\Presensi\RekapKehadiran;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Operasional presensi petugas (REST): pantau, koreksi, rekap, hari libur. */
class PantauPresensiApiController extends ApiController
{
    /** `?tanggal=YYYY-MM-DD&sesi={id}` (bawaan hari ini & sesi yang sedang/terakhir dibuka). */
    public function pantau(Request $request, PantauPresensi $pantau): JsonResponse
    {
        $sesi = $request->integer('sesi');

        return response()->json(['data' => $pantau->data($this->pengguna($request), $request->string('tanggal')->toString(), $sesi > 0 ? $sesi : null)]);
    }

    public function koreksi(KoreksiKehadiranRequest $request, LayananKoreksi $layanan): JsonResponse
    {
        $hasil = $layanan->simpan($this->pengguna($request), $request->validated());

        return response()->json(['message' => $hasil->pesan, 'data' => [
            'id' => $hasil->data->id,
            'status' => $hasil->data->status->value,
            'alasan' => $hasil->data->alasan,
            'oleh' => $hasil->data->pencatat->name,
        ]]);
    }

    public function hapusKoreksi(Request $request, KoreksiKehadiran $koreksi, LayananKoreksi $layanan): JsonResponse
    {
        return $this->pesan($layanan->hapus($this->pengguna($request), $koreksi)->pesan);
    }

    /** `?dari&sampai&gedung_id&q&urut` (maks. 31 hari), siswa asrama saja. */
    public function rekap(Request $request, RekapKehadiran $rekap): JsonResponse
    {
        return response()->json(['data' => $rekap->data($this->pengguna($request), $request->query())]);
    }

    public function hariLibur(LayananHariLibur $layanan): AnonymousResourceCollection
    {
        return HariLiburResource::collection($layanan->daftar());
    }

    public function simpanLibur(HariLiburRequest $request, LayananHariLibur $layanan): JsonResponse
    {
        $hasil = $layanan->simpan($request->validated());

        return $this->pesan($hasil->pesan, new HariLiburResource($hasil->data), 201);
    }

    public function perbaruiLibur(HariLiburRequest $request, HariLibur $libur, LayananHariLibur $layanan): JsonResponse
    {
        $hasil = $layanan->perbarui($libur, $request->validated());

        return $this->pesan($hasil->pesan, new HariLiburResource($hasil->data));
    }

    public function hapusLibur(HariLibur $libur, LayananHariLibur $layanan): JsonResponse
    {
        return $this->pesan($layanan->hapus($libur)->pesan);
    }
}
