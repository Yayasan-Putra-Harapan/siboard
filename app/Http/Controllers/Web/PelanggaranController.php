<?php

namespace App\Http\Controllers\Web;

use App\Http\Requests\Asrama\KategoriPelanggaranRequest;
use App\Http\Requests\Asrama\PelanggaranRequest;
use App\Http\Requests\Asrama\PembinaanRequest;
use App\Http\Resources\KategoriPelanggaranResource;
use App\Http\Resources\PelanggaranResource;
use App\Models\KategoriPelanggaran;
use App\Models\Pelanggaran;
use App\Services\Asrama\LayananPelanggaran;
use App\Services\LayananOpsi;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Kategori pelanggaran, pelanggaran, dan pembinaan. */
class PelanggaranController extends WebController
{
    public function __construct(private readonly LayananPelanggaran $layanan) {}

    public function kategori(): Response
    {
        return Inertia::render('Asrama/KategoriPelanggaran', [
            'kategori' => KategoriPelanggaranResource::collection($this->layanan->daftarKategori()),
        ]);
    }

    public function simpanKategori(KategoriPelanggaranRequest $request): RedirectResponse
    {
        return $this->berhasil($this->layanan->simpanKategori($request->validated()));
    }

    public function perbaruiKategori(KategoriPelanggaranRequest $request, KategoriPelanggaran $kategori): RedirectResponse
    {
        return $this->berhasil($this->layanan->perbaruiKategori($kategori, $request->validated()));
    }

    public function hapusKategori(KategoriPelanggaran $kategori): RedirectResponse
    {
        return $this->berhasil($this->layanan->hapusKategori($kategori));
    }

    /** Query URL: q, tingkat, status, dari, sampai, page. */
    public function index(Request $request, LayananOpsi $opsi): Response
    {
        $user = $this->pengguna($request);

        return Inertia::render('Asrama/Pelanggaran/Index', [
            'pelanggaran' => PelanggaranResource::collection(
                $this->layanan->daftar($user, $request->only(['q', 'tingkat', 'status', 'dari', 'sampai'])),
            ),
            'poinTertinggi' => fn () => $this->layanan->poinTertinggi($user),
            'opsiSiswa' => fn () => $opsi->siswa($user),
            'opsiKategori' => fn () => $opsi->kategoriPelanggaran(),
        ]);
    }

    public function store(PelanggaranRequest $request): RedirectResponse
    {
        /** @var array{siswa_id: int, kategori_pelanggaran_id: int, tanggal: string, deskripsi?: string|null} $data */
        $data = $request->validated();

        return $this->berhasil($this->layanan->catat($this->pengguna($request), $data));
    }

    public function show(Request $request, Pelanggaran $pelanggaran): Response
    {
        $detail = $this->layanan->detail($this->pengguna($request), $pelanggaran);

        return Inertia::render('Asrama/Pelanggaran/Show', [
            'pelanggaran' => (new PelanggaranResource($detail['pelanggaran']))->resolve(),
            'meta' => [
                'total_poin_siswa' => $detail['total_poin_siswa'],
                'boleh_membina' => $detail['boleh_membina'],
            ],
        ]);
    }

    public function destroy(Pelanggaran $pelanggaran): RedirectResponse
    {
        return $this->berhasil($this->layanan->hapus($pelanggaran), route('pelanggaran.index'));
    }

    public function bina(PembinaanRequest $request, Pelanggaran $pelanggaran): RedirectResponse
    {
        /** @var array{tanggal: string, tindakan: string, catatan?: string|null, status_pembinaan: string} $data */
        $data = $request->validated();

        return $this->berhasil($this->layanan->bina($this->pengguna($request), $pelanggaran, $data));
    }
}
