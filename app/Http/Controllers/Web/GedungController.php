<?php

namespace App\Http\Controllers\Web;

use App\Http\Requests\Master\AreaGedungRequest;
use App\Http\Requests\Master\GedungRequest;
use App\Http\Resources\GedungResource;
use App\Models\Gedung;
use App\Services\LayananOpsi;
use App\Services\Master\LayananGedung;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/** Gedung & area (admin, pengelola). */
class GedungController extends WebController
{
    public function __construct(private readonly LayananGedung $layanan) {}

    public function index(LayananOpsi $opsi): Response
    {
        return Inertia::render('Master/Gedung/Index', [
            'gedung' => GedungResource::collection($this->layanan->daftar()),
            'opsiMusyrif' => fn () => $opsi->musyrif(),
        ]);
    }

    public function store(GedungRequest $request): RedirectResponse
    {
        return $this->berhasil($this->layanan->simpan($request->validated()));
    }

    public function update(GedungRequest $request, Gedung $gedung): RedirectResponse
    {
        return $this->berhasil($this->layanan->perbarui($gedung, $request->validated()));
    }

    public function destroy(Gedung $gedung): RedirectResponse
    {
        return $this->berhasil($this->layanan->hapus($gedung), route('gedung.index'));
    }

    /** Editor poligon area; gedung lain ikut dikirim agar terlihat di peta sebagai acuan. */
    public function area(Gedung $gedung): Response
    {
        return Inertia::render('Master/Gedung/Area', [
            'gedung' => (new GedungResource($this->layanan->muat($gedung)))->resolve(),
            'semua' => GedungResource::collection($this->layanan->daftar()),
            // Titik tengah peta bila gedung belum punya poligon (ASRAMA_PETA_* di .env).
            'peta' => config('asrama.peta'),
        ]);
    }

    public function simpanArea(AreaGedungRequest $request, Gedung $gedung): RedirectResponse
    {
        return $this->berhasil($this->layanan->simpanArea($gedung, $request->titik()));
    }
}
