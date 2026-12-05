<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Presensi\SesiPresensiRequest;
use App\Http\Resources\SesiPresensiResource;
use App\Models\SesiPresensi;
use App\Services\Presensi\LayananSesiPresensi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Pengaturan sesi presensi (admin & pengelola). */
class SesiPresensiApiController extends ApiController
{
    public function __construct(private readonly LayananSesiPresensi $layanan) {}

    public function index(): AnonymousResourceCollection
    {
        return SesiPresensiResource::collection($this->layanan->daftar());
    }

    /** Pilihan lokasi sah: semua gedung + tanda punya area & aktif. */
    public function opsiGedung(): JsonResponse
    {
        return response()->json(['data' => $this->layanan->opsiGedung()]);
    }

    public function store(SesiPresensiRequest $request): JsonResponse
    {
        $hasil = $this->layanan->simpan($request->validated());

        return $this->pesan($hasil->pesan, new SesiPresensiResource($hasil->data), 201);
    }

    public function update(SesiPresensiRequest $request, SesiPresensi $sesi): JsonResponse
    {
        $hasil = $this->layanan->perbarui($sesi, $request->validated());

        return $this->pesan($hasil->pesan, new SesiPresensiResource($hasil->data));
    }

    public function destroy(SesiPresensi $sesi): JsonResponse
    {
        return $this->pesan($this->layanan->hapus($sesi)->pesan);
    }
}
