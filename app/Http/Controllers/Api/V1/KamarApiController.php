<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Asrama\KamarRequest;
use App\Http\Requests\Asrama\PenghuniRequest;
use App\Http\Resources\KamarResource;
use App\Http\Resources\PenghuniKamarResource;
use App\Models\Kamar;
use App\Models\PenghuniKamar;
use App\Services\Asrama\LayananKamar;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Kamar & penghuni. */
class KamarApiController extends ApiController
{
    public function __construct(private readonly LayananKamar $layanan) {}

    /** Kamar di gedung asrama yang terlihat (musyrif: gedung binaan). Query: gedung_id. */
    public function index(Request $request): AnonymousResourceCollection
    {
        return KamarResource::collection($this->layanan->daftar($this->pengguna($request), $request->integer('gedung_id')));
    }

    /** Detail kamar + penghuni aktif + riwayat penghuni. */
    public function show(Request $request, Kamar $kamar): JsonResponse
    {
        return response()->json(['data' => $this->layanan->detail($this->pengguna($request), $kamar)]);
    }

    public function store(KamarRequest $request): JsonResponse
    {
        $hasil = $this->layanan->simpan($request->validated());

        return $this->pesan($hasil->pesan, new KamarResource($hasil->data), 201);
    }

    public function update(KamarRequest $request, Kamar $kamar): JsonResponse
    {
        $hasil = $this->layanan->perbarui($kamar, $request->validated());

        return $this->pesan($hasil->pesan, new KamarResource($hasil->data));
    }

    public function destroy(Kamar $kamar): JsonResponse
    {
        return $this->pesan($this->layanan->hapus($kamar)->pesan);
    }

    /** Tempatkan siswa yang belum punya kamar ke kamar ini. */
    public function tempatkan(PenghuniRequest $request, Kamar $kamar): JsonResponse
    {
        /** @var array{user_id: int, no_kasur?: string|null, tanggal_masuk: string} $data */
        $data = $request->validated();
        $hasil = $this->layanan->tempatkan($kamar, $data);

        return $this->pesan($hasil->pesan, new PenghuniKamarResource($hasil->data), 201);
    }

    public function pindah(PenghuniRequest $request, PenghuniKamar $penghuni): JsonResponse
    {
        /** @var array{kamar_tujuan_id: int, tanggal: string, no_kasur?: string|null} $data */
        $data = $request->validated();
        $hasil = $this->layanan->pindah($penghuni, $data);

        return $this->pesan($hasil->pesan, new PenghuniKamarResource($hasil->data));
    }

    public function keluar(PenghuniRequest $request, PenghuniKamar $penghuni): JsonResponse
    {
        /** @var array{tanggal_keluar: string, alasan_keluar: string} $data */
        $data = $request->validated();
        $hasil = $this->layanan->keluar($penghuni, $data);

        return $this->pesan($hasil->pesan, new PenghuniKamarResource($hasil->data));
    }
}
