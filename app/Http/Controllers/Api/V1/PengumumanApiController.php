<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Asrama\PengumumanRequest;
use App\Http\Resources\PengumumanResource;
use App\Models\Pengumuman;
use App\Services\Asrama\LayananPengumuman;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Kelola pengumuman (termasuk draf). Pengumuman untuk pengguna ada di GET /dasbor. */
class PengumumanApiController extends ApiController
{
    public function __construct(private readonly LayananPengumuman $layanan) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return PengumumanResource::collection($this->layanan->daftar($request->integer('per_page', 15)));
    }

    public function store(PengumumanRequest $request): JsonResponse
    {
        $hasil = $this->layanan->simpan($this->pengguna($request), $request->validated());

        return $this->pesan($hasil->pesan, new PengumumanResource($hasil->data), 201);
    }

    public function update(PengumumanRequest $request, Pengumuman $pengumuman): JsonResponse
    {
        $hasil = $this->layanan->perbarui($pengumuman, $request->validated());

        return $this->pesan($hasil->pesan, new PengumumanResource($hasil->data));
    }

    public function destroy(Pengumuman $pengumuman): JsonResponse
    {
        return $this->pesan($this->layanan->hapus($pengumuman)->pesan);
    }
}
