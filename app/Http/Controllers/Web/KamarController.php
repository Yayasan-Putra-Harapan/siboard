<?php

namespace App\Http\Controllers\Web;

use App\Http\Requests\Asrama\KamarRequest;
use App\Http\Requests\Asrama\PenghuniRequest;
use App\Http\Resources\KamarResource;
use App\Models\Kamar;
use App\Models\PenghuniKamar;
use App\Services\Asrama\LayananKamar;
use App\Services\LayananOpsi;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Kamar & penghuni. Musyrif hanya melihat; admin & pengelola menempatkan dan memindahkan. */
class KamarController extends WebController
{
    public function __construct(
        private readonly LayananKamar $layanan,
        private readonly LayananOpsi $opsi,
    ) {}

    /** Query URL: gedung (id gedung asrama). */
    public function index(Request $request): Response
    {
        $user = $this->pengguna($request);

        return Inertia::render('Asrama/Kamar/Index', [
            'kamar' => KamarResource::collection($this->layanan->daftar($user, $request->integer('gedung'))),
            'opsiGedung' => fn () => $this->opsi->gedungAsrama($user),
        ]);
    }

    public function show(Request $request, Kamar $kamar): Response
    {
        $user = $this->pengguna($request);
        $detail = $this->layanan->detail($user, $kamar);
        $kelola = $user->can('kelola-asrama');

        return Inertia::render('Asrama/Kamar/Show', [
            'kamar' => $detail,
            'opsiSiswaTanpaKamar' => fn () => $kelola ? $this->opsi->siswaTanpaKamar($kamar->gedung->peruntukan) : [],
            'opsiKamarTersedia' => fn () => $kelola ? $this->opsi->kamarTersedia($kamar->id) : [],
        ]);
    }

    public function store(KamarRequest $request): RedirectResponse
    {
        return $this->berhasil($this->layanan->simpan($request->validated()));
    }

    public function update(KamarRequest $request, Kamar $kamar): RedirectResponse
    {
        return $this->berhasil($this->layanan->perbarui($kamar, $request->validated()));
    }

    public function destroy(Kamar $kamar): RedirectResponse
    {
        return $this->berhasil($this->layanan->hapus($kamar), route('kamar.index'));
    }

    public function tempatkan(PenghuniRequest $request, Kamar $kamar): RedirectResponse
    {
        /** @var array{user_id: int, no_kasur?: string|null, tanggal_masuk: string} $data */
        $data = $request->validated();

        return $this->berhasil($this->layanan->tempatkan($kamar, $data));
    }

    public function pindah(PenghuniRequest $request, PenghuniKamar $penghuni): RedirectResponse
    {
        /** @var array{kamar_tujuan_id: int, tanggal: string, no_kasur?: string|null} $data */
        $data = $request->validated();

        return $this->berhasil($this->layanan->pindah($penghuni, $data));
    }

    public function keluar(PenghuniRequest $request, PenghuniKamar $penghuni): RedirectResponse
    {
        /** @var array{tanggal_keluar: string, alasan_keluar: string} $data */
        $data = $request->validated();

        return $this->berhasil($this->layanan->keluar($penghuni, $data));
    }
}
