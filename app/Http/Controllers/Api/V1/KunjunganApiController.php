<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Asrama\KunjunganRequest;
use App\Http\Resources\KunjunganResource;
use App\Models\Kunjungan;
use App\Services\Asrama\LayananKunjungan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class KunjunganApiController extends ApiController
{
    public function __construct(private readonly LayananKunjungan $layanan) {}

    /** Query: tab (hari-ini|mendatang|berlangsung|riwayat), q, page, per_page. Respons menyertakan `jumlah` per tab. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $hasil = $this->layanan->daftar(
            $this->pengguna($request),
            $request->string('tab')->value(),
            $request->string('q')->value(),
            $request->integer('per_page', 15),
        );

        return KunjunganResource::collection($hasil['kunjungan'])->additional(['jumlah' => $hasil['jumlah']]);
    }

    public function store(KunjunganRequest $request): JsonResponse
    {
        $hasil = $this->layanan->jadwalkan($this->pengguna($request), $request->validated());

        return $this->pesan($hasil->pesan, new KunjunganResource($hasil->data), 201);
    }

    public function update(KunjunganRequest $request, Kunjungan $kunjungan): JsonResponse
    {
        $hasil = $this->layanan->perbarui($this->pengguna($request), $kunjungan, $request->validated());

        return $this->pesan($hasil->pesan, new KunjunganResource($hasil->data));
    }

    /** Aksi: check-in | check-out | batal. */
    public function proses(Request $request, Kunjungan $kunjungan, string $aksi): JsonResponse
    {
        $hasil = $this->layanan->proses($this->pengguna($request), $kunjungan, $aksi);

        return $this->pesan($hasil->pesan, new KunjunganResource($hasil->data));
    }
}
