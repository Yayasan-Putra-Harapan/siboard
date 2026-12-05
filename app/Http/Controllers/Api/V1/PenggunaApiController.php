<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Master\PenggunaRequest;
use App\Http\Requests\Master\SinkronisasiRequest;
use App\Http\Resources\PenggunaResource;
use App\Http\Resources\RiwayatSinkronisasiResource;
use App\Models\User;
use App\Services\Master\LayananPengguna;
use App\Services\MasterData\InfoSinkronisasi;
use App\Services\MasterData\Sinkronisasi;
use App\Services\MasterData\SinkronisasiSedangBerjalan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Master Pengguna + sinkronisasi Master Data (admin).
 */
class PenggunaApiController extends ApiController
{
    public function __construct(private readonly LayananPengguna $layanan) {}

    /** Query: q, role, status (aktif|nonaktif), sumber (master|lokal), per_page (maks. 100). */
    public function index(Request $request): AnonymousResourceCollection
    {
        return PenggunaResource::collection($this->layanan->daftar(
            $request->only(['q', 'role', 'status', 'sumber']),
            $request->integer('per_page', 15),
        ));
    }

    public function show(User $pengguna): PenggunaResource
    {
        return new PenggunaResource($this->layanan->muat($pengguna));
    }

    public function store(PenggunaRequest $request): JsonResponse
    {
        $hasil = $this->layanan->simpanLokal($request->validated());

        return $this->pesan($hasil->pesan, new PenggunaResource($hasil->data), 201);
    }

    public function update(PenggunaRequest $request, User $pengguna): JsonResponse
    {
        $hasil = $this->layanan->perbarui($pengguna, $this->pengguna($request), $request->validated());

        return $this->pesan($hasil->pesan, new PenggunaResource($hasil->data));
    }

    public function destroy(Request $request, User $pengguna): JsonResponse
    {
        return $this->pesan($this->layanan->hapus($pengguna, $this->pengguna($request))->pesan);
    }

    public function sinkronisasi(InfoSinkronisasi $info): JsonResponse
    {
        return response()->json($info->ringkas());
    }

    /** 200 berhasil, 503 Master Data gagal, 409 sedang berjalan. */
    public function sinkronkan(SinkronisasiRequest $request, Sinkronisasi $sinkronisasi): JsonResponse
    {
        try {
            $riwayat = $sinkronisasi->jalankan($request->bagian(), 'manual', $this->pengguna($request));
        } catch (SinkronisasiSedangBerjalan $e) {
            abort(409, $e->getMessage());
        }

        $riwayat->load('pemicuPengguna:id,name');
        $sukses = $riwayat->status->value === 'sukses';

        return $this->pesan(
            $sukses ? "Sinkronisasi selesai. {$riwayat->pesan}" : "Sinkronisasi gagal: {$riwayat->pesan}",
            new RiwayatSinkronisasiResource($riwayat),
            $sukses ? 200 : 503,
        );
    }
}
