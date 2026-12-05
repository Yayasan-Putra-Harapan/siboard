<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Master\AreaGedungRequest;
use App\Http\Requests\Master\GedungRequest;
use App\Http\Resources\GedungResource;
use App\Models\Gedung;
use App\Services\Master\LayananGedung;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class GedungApiController extends ApiController
{
    public function __construct(private readonly LayananGedung $layanan) {}

    public function index(): AnonymousResourceCollection
    {
        return GedungResource::collection($this->layanan->daftar());
    }

    public function show(Gedung $gedung): GedungResource
    {
        return new GedungResource($this->layanan->muat($gedung));
    }

    public function store(GedungRequest $request): JsonResponse
    {
        $hasil = $this->layanan->simpan($request->validated());

        return $this->pesan($hasil->pesan, new GedungResource($hasil->data), 201);
    }

    public function update(GedungRequest $request, Gedung $gedung): JsonResponse
    {
        $hasil = $this->layanan->perbarui($gedung, $request->validated());

        return $this->pesan($hasil->pesan, new GedungResource($hasil->data));
    }

    public function destroy(Gedung $gedung): JsonResponse
    {
        return $this->pesan($this->layanan->hapus($gedung)->pesan);
    }

    public function simpanArea(AreaGedungRequest $request, Gedung $gedung): JsonResponse
    {
        $hasil = $this->layanan->simpanArea($gedung, $request->titik());

        return $this->pesan($hasil->pesan, new GedungResource($hasil->data));
    }
}
