<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Asrama\CatatanAksiRequest;
use App\Http\Requests\Asrama\DispensasiRequest;
use App\Http\Requests\Asrama\IzinRequest;
use App\Http\Requests\Asrama\IzinUbahRequest;
use App\Http\Resources\IzinResource;
use App\Models\Izin;
use App\Services\Asrama\LayananIzin;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class IzinApiController extends ApiController
{
    public function __construct(private readonly LayananIzin $layanan) {}

    /**
     * Petugas: izin siswa binaannya. Siswa: izinnya sendiri.
     * Query: tab (menunggu|aktif|terlambat|riwayat|semua), q, page, per_page. Respons menyertakan `jumlah` per tab.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $hasil = $this->layanan->daftar(
            $this->pengguna($request),
            $request->string('tab')->value(),
            $request->string('q')->value(),
            $request->integer('per_page', 15),
        );

        return IzinResource::collection($hasil['izin'])->additional(['jumlah' => $hasil['jumlah']]);
    }

    public function store(IzinRequest $request): JsonResponse
    {
        $hasil = $this->layanan->ajukan($this->pengguna($request), $request->validated());

        return $this->pesan($hasil->pesan, new IzinResource($hasil->data), 201);
    }

    /** Aksi: setujui | tolak | batalkan | keluar | kembali. Body opsional: {"catatan": "..."}. */
    public function proses(CatatanAksiRequest $request, Izin $izin, string $aksi): JsonResponse
    {
        $hasil = $this->layanan->proses($this->pengguna($request), $izin, $aksi, $request->catatan());

        return $this->pesan($hasil->pesan, new IzinResource($hasil->data));
    }

    /** Foto bukti (disk privat): hanya siswa pemilik dan petugas yang boleh melihat siswanya. */
    public function bukti(Request $request, Izin $izin): StreamedResponse
    {
        $path = $this->layanan->pathBukti($this->pengguna($request), $izin);

        return Storage::disk(LayananIzin::DISK_BUKTI)->response($path, null, [
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** Ubah izin yang masih menunggu persetujuan. POST (bukan PUT) karena membawa file. */
    public function update(IzinUbahRequest $request, Izin $izin): JsonResponse
    {
        $hasil = $this->layanan->ubah($this->pengguna($request), $izin, $request->validated());

        return $this->pesan($hasil->pesan, new IzinResource($hasil->data));
    }

    /** Dispensasi massal (petugas): kegiatan resmi untuk banyak siswa sekaligus. */
    public function dispensasi(DispensasiRequest $request): JsonResponse
    {
        $hasil = $this->layanan->dispensasi($this->pengguna($request), $request->validated());

        return response()->json([
            'message' => $hasil->pesan,
            'data' => IzinResource::collection(array_map(fn (Izin $i) => $this->layanan->muat($i), $hasil->data)),
        ], 201);
    }
}
