<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\SiswaMonitoringResource;
use App\Models\User;
use App\Services\Asrama\LayananSiswa;
use App\Services\MasterData\ProfilMasterPengguna;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Monitoring siswa asrama: daftar siswa binaan + profil 360° per siswa.
 * Siswa sendiri bisa membuka profilnya (GET /siswa/{id miliknya}).
 */
class SiswaApiController extends ApiController
{
    public function __construct(private readonly LayananSiswa $layanan) {}

    /** Query: q, gedung_id, kondisi (semua|belum-kamar|sedang-keluar|sakit), page, per_page. */
    public function index(Request $request): AnonymousResourceCollection
    {
        return SiswaMonitoringResource::collection($this->layanan->daftar(
            $this->pengguna($request),
            [
                'q' => $request->string('q')->value(),
                'gedung_id' => $request->integer('gedung_id'),
                'kondisi' => $request->string('kondisi')->value(),
            ],
            $request->integer('per_page', 20),
        ));
    }

    /** Profil 360° + `master` (detail dari API Master Data: unit, kontak, orang tua/wali). */
    public function show(Request $request, User $siswa, ProfilMasterPengguna $master): JsonResponse
    {
        $profil = $this->layanan->profil($this->pengguna($request), $siswa);

        return response()->json(['data' => $profil + ['master' => $master->untuk($siswa)]]);
    }
}
