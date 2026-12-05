<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Asrama\KategoriPelanggaranRequest;
use App\Http\Requests\Asrama\PelanggaranRequest;
use App\Http\Requests\Asrama\PembinaanRequest;
use App\Http\Resources\KategoriPelanggaranResource;
use App\Http\Resources\PelanggaranResource;
use App\Models\KategoriPelanggaran;
use App\Models\Pelanggaran;
use App\Services\Asrama\LayananPelanggaran;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Kategori pelanggaran, pelanggaran, dan pembinaan. */
class PelanggaranApiController extends ApiController
{
    public function __construct(private readonly LayananPelanggaran $layanan) {}

    public function kategori(): AnonymousResourceCollection
    {
        return KategoriPelanggaranResource::collection($this->layanan->daftarKategori());
    }

    public function simpanKategori(KategoriPelanggaranRequest $request): JsonResponse
    {
        $hasil = $this->layanan->simpanKategori($request->validated());

        return $this->pesan($hasil->pesan, new KategoriPelanggaranResource($hasil->data), 201);
    }

    public function perbaruiKategori(KategoriPelanggaranRequest $request, KategoriPelanggaran $kategori): JsonResponse
    {
        $hasil = $this->layanan->perbaruiKategori($kategori, $request->validated());

        return $this->pesan($hasil->pesan, new KategoriPelanggaranResource($hasil->data));
    }

    public function hapusKategori(KategoriPelanggaran $kategori): JsonResponse
    {
        return $this->pesan($this->layanan->hapusKategori($kategori)->pesan);
    }

    /** Query: q, tingkat, status (status pembinaan), dari, sampai (YYYY-MM-DD), page, per_page. */
    public function index(Request $request): AnonymousResourceCollection
    {
        return PelanggaranResource::collection($this->layanan->daftar(
            $this->pengguna($request),
            $request->only(['q', 'tingkat', 'status', 'dari', 'sampai']),
            $request->integer('per_page', 15),
        ));
    }

    /** Lima siswa dengan total poin pelanggaran tertinggi di wilayah pengguna. */
    public function poinTertinggi(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->layanan->poinTertinggi($this->pengguna($request))]);
    }

    public function store(PelanggaranRequest $request): JsonResponse
    {
        /** @var array{siswa_id: int, kategori_pelanggaran_id: int, tanggal: string, deskripsi?: string|null} $data */
        $data = $request->validated();
        $hasil = $this->layanan->catat($this->pengguna($request), $data);

        return $this->pesan($hasil->pesan, new PelanggaranResource($hasil->data), 201);
    }

    /** Detail + riwayat pembinaan; siswa bisa membuka pelanggarannya sendiri. */
    public function show(Request $request, Pelanggaran $pelanggaran): JsonResponse
    {
        $detail = $this->layanan->detail($this->pengguna($request), $pelanggaran);

        return response()->json([
            'data' => new PelanggaranResource($detail['pelanggaran']),
            'meta' => [
                'total_poin_siswa' => $detail['total_poin_siswa'],
                'boleh_membina' => $detail['boleh_membina'],
            ],
        ]);
    }

    public function destroy(Pelanggaran $pelanggaran): JsonResponse
    {
        return $this->pesan($this->layanan->hapus($pelanggaran)->pesan);
    }

    /** Tambah catatan tindakan pembinaan, sekaligus memperbarui status pembinaan pelanggaran. */
    public function bina(PembinaanRequest $request, Pelanggaran $pelanggaran): JsonResponse
    {
        /** @var array{tanggal: string, tindakan: string, catatan?: string|null, status_pembinaan: string} $data */
        $data = $request->validated();
        $hasil = $this->layanan->bina($this->pengguna($request), $pelanggaran, $data);

        return $this->pesan($hasil->pesan, new PelanggaranResource($hasil->data), 201);
    }
}
