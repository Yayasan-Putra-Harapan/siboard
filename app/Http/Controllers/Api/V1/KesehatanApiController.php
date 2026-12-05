<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Asrama\KesehatanRequest;
use App\Http\Resources\CatatanKesehatanResource;
use App\Models\CatatanKesehatan;
use App\Services\Asrama\LayananKesehatan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class KesehatanApiController extends ApiController
{
    public function __construct(private readonly LayananKesehatan $layanan) {}

    /** Query: q, status (aktif = belum sembuh [bawaan] | semua | observasi | istirahat | dirujuk | sembuh), page, per_page. */
    public function index(Request $request): AnonymousResourceCollection
    {
        return CatatanKesehatanResource::collection($this->layanan->daftar(
            $this->pengguna($request),
            $request->string('q')->value(),
            $request->string('status')->value(),
            $request->integer('per_page', 15),
        ));
    }

    public function store(KesehatanRequest $request): JsonResponse
    {
        $hasil = $this->layanan->catat($this->pengguna($request), $request->validated());

        return $this->pesan($hasil->pesan, new CatatanKesehatanResource($hasil->data), 201);
    }

    public function update(KesehatanRequest $request, CatatanKesehatan $catatan): JsonResponse
    {
        $hasil = $this->layanan->perbarui($this->pengguna($request), $catatan, $request->validated());

        return $this->pesan($hasil->pesan, new CatatanKesehatanResource($hasil->data));
    }
}
