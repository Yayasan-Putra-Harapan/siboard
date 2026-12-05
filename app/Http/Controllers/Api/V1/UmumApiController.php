<?php

namespace App\Http\Controllers\Api\V1;

use App\Services\LayananDasbor;
use App\Services\LayananOpsi;
use App\Services\Referensi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Referensi enum, dasbor, dan daftar pilihan dinamis ({value, label}).
 */
class UmumApiController extends ApiController
{
    public function __construct(private readonly LayananOpsi $opsi) {}

    /** Nilai tetap (enum) untuk isian pilihan; cukup diambil sekali lalu di-cache klien. */
    public function referensi(): JsonResponse
    {
        return response()->json(['data' => Referensi::data()]);
    }

    public function dasbor(Request $request, LayananDasbor $dasbor): JsonResponse
    {
        return response()->json(['data' => $dasbor->untuk($this->pengguna($request))]);
    }

    public function opsiSiswa(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->opsi->siswa($this->pengguna($request))]);
    }

    /** `?peruntukan=L|P` menyaring jenis kelamin. */
    public function opsiSiswaTanpaKamar(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->opsi->siswaTanpaKamar($request->string('peruntukan')->value())]);
    }

    public function opsiGedungAsrama(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->opsi->gedungAsrama($this->pengguna($request))]);
    }

    /** `?kecuali=<kamar_id>` untuk tujuan pindah kamar. */
    public function opsiKamarTersedia(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->opsi->kamarTersedia($request->integer('kecuali'))]);
    }

    public function opsiMusyrif(): JsonResponse
    {
        return response()->json(['data' => $this->opsi->musyrif()]);
    }

    public function opsiKategoriPelanggaran(): JsonResponse
    {
        return response()->json(['data' => $this->opsi->kategoriPelanggaran()]);
    }
}
