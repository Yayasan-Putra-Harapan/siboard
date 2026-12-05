<?php

namespace App\Http\Controllers\Web;

use App\Enums\StatusSinkronisasi;
use App\Http\Requests\Master\PenggunaRequest;
use App\Http\Requests\Master\SinkronisasiRequest;
use App\Http\Resources\PenggunaResource;
use App\Models\User;
use App\Services\Master\LayananPengguna;
use App\Services\MasterData\InfoSinkronisasi;
use App\Services\MasterData\Sinkronisasi;
use App\Services\MasterData\SinkronisasiSedangBerjalan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Master Pengguna + sinkronisasi Master Data (admin). */
class PenggunaController extends WebController
{
    public function __construct(private readonly LayananPengguna $layanan) {}

    public function index(Request $request, InfoSinkronisasi $info): Response
    {
        return Inertia::render('Master/Pengguna', [
            'pengguna' => PenggunaResource::collection($this->layanan->daftar($request->only(['q', 'role', 'status', 'sumber']))),
            'sinkronisasi' => fn () => $info->ringkas(),
        ]);
    }

    public function store(PenggunaRequest $request): RedirectResponse
    {
        return $this->berhasil($this->layanan->simpanLokal($request->validated()));
    }

    public function update(PenggunaRequest $request, User $pengguna): RedirectResponse
    {
        return $this->berhasil($this->layanan->perbarui($pengguna, $this->pengguna($request), $request->validated()));
    }

    public function destroy(Request $request, User $pengguna): RedirectResponse
    {
        return $this->berhasil($this->layanan->hapus($pengguna, $this->pengguna($request)));
    }

    public function sinkronkan(SinkronisasiRequest $request, Sinkronisasi $sinkronisasi): RedirectResponse
    {
        try {
            $riwayat = $sinkronisasi->jalankan($request->bagian(), 'manual', $this->pengguna($request));
        } catch (SinkronisasiSedangBerjalan $e) {
            return $this->gagal($e->getMessage());
        }

        return $riwayat->status === StatusSinkronisasi::Sukses
            ? $this->berhasil("Sinkronisasi selesai. {$riwayat->pesan}")
            : $this->gagal("Sinkronisasi gagal: {$riwayat->pesan}");
    }
}
