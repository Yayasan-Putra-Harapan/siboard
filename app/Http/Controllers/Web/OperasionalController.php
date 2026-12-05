<?php

namespace App\Http\Controllers\Web;

use App\Http\Requests\Asrama\KesehatanRequest;
use App\Http\Requests\Asrama\KunjunganRequest;
use App\Http\Requests\Asrama\PengumumanRequest;
use App\Http\Resources\CatatanKesehatanResource;
use App\Http\Resources\KunjunganResource;
use App\Http\Resources\PengumumanResource;
use App\Http\Resources\SiswaMonitoringResource;
use App\Models\CatatanKesehatan;
use App\Models\Kunjungan;
use App\Models\Pengumuman;
use App\Models\User;
use App\Services\Asrama\LayananKesehatan;
use App\Services\Asrama\LayananKunjungan;
use App\Services\Asrama\LayananPengumuman;
use App\Services\Asrama\LayananSiswa;
use App\Services\LayananOpsi;
use App\Services\MasterData\ProfilMasterPengguna;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Operasional asrama harian: monitoring siswa, kunjungan, kesehatan, pengumuman.
 */
class OperasionalController extends WebController
{
    public function __construct(private readonly LayananOpsi $opsi) {}

    /* ------------------------------------------------------------------ monitoring siswa */

    /** Query URL: q, gedung, kondisi, page. */
    public function siswa(Request $request, LayananSiswa $layanan): Response
    {
        $user = $this->pengguna($request);

        return Inertia::render('Asrama/Siswa/Index', [
            'siswa' => SiswaMonitoringResource::collection($layanan->daftar($user, [
                'q' => $request->string('q')->value(),
                'gedung_id' => $request->integer('gedung'),
                'kondisi' => $request->string('kondisi')->value(),
            ])),
            'opsiGedung' => fn () => $this->opsi->gedungAsrama($user),
        ]);
    }

    public function profilSiswa(Request $request, User $siswa, LayananSiswa $layanan, ProfilMasterPengguna $master): Response
    {
        $pengguna = $this->pengguna($request);
        // Diperiksa di sini karena permintaan susulan prop `master` tidak menjalankan profil().
        $layanan->pastikanBolehDilihat($pengguna, $siswa);

        return Inertia::render('Asrama/Siswa/Show', [
            'profil' => fn () => $layanan->profil($pengguna, $siswa),
            // Diambil dari API Master Data setelah halaman tampil, jadi halaman tidak menunggu Master Data.
            'master' => Inertia::defer(fn () => $master->untuk($siswa)),
        ]);
    }

    /* ------------------------------------------------------------------ kunjungan */

    /** Query URL: tab, q, page. */
    public function kunjungan(Request $request, LayananKunjungan $layanan): Response
    {
        $user = $this->pengguna($request);
        $hasil = $layanan->daftar($user, $request->string('tab')->value(), $request->string('q')->value());

        return Inertia::render('Asrama/Kunjungan', [
            'kunjungan' => KunjunganResource::collection($hasil['kunjungan'])->additional(['jumlah' => $hasil['jumlah']]),
            'opsiSiswa' => fn () => $this->opsi->siswa($user),
        ]);
    }

    public function jadwalkanKunjungan(KunjunganRequest $request, LayananKunjungan $layanan): RedirectResponse
    {
        return $this->berhasil($layanan->jadwalkan($this->pengguna($request), $request->validated()));
    }

    public function perbaruiKunjungan(KunjunganRequest $request, Kunjungan $kunjungan, LayananKunjungan $layanan): RedirectResponse
    {
        return $this->berhasil($layanan->perbarui($this->pengguna($request), $kunjungan, $request->validated()));
    }

    public function prosesKunjungan(Request $request, Kunjungan $kunjungan, string $aksi, LayananKunjungan $layanan): RedirectResponse
    {
        return $this->berhasil($layanan->proses($this->pengguna($request), $kunjungan, $aksi));
    }

    /* ------------------------------------------------------------------ kesehatan */

    /** Query URL: q, status, page. */
    public function kesehatan(Request $request, LayananKesehatan $layanan): Response
    {
        $user = $this->pengguna($request);

        return Inertia::render('Asrama/Kesehatan', [
            'catatan' => CatatanKesehatanResource::collection(
                $layanan->daftar($user, $request->string('q')->value(), $request->string('status')->value()),
            ),
            'opsiSiswa' => fn () => $this->opsi->siswa($user),
        ]);
    }

    public function catatKesehatan(KesehatanRequest $request, LayananKesehatan $layanan): RedirectResponse
    {
        return $this->berhasil($layanan->catat($this->pengguna($request), $request->validated()));
    }

    public function perbaruiKesehatan(KesehatanRequest $request, CatatanKesehatan $catatan, LayananKesehatan $layanan): RedirectResponse
    {
        return $this->berhasil($layanan->perbarui($this->pengguna($request), $catatan, $request->validated()));
    }

    /* ------------------------------------------------------------------ pengumuman */

    public function pengumuman(LayananPengumuman $layanan): Response
    {
        return Inertia::render('Asrama/Pengumuman', [
            'pengumuman' => PengumumanResource::collection($layanan->daftar()),
        ]);
    }

    public function simpanPengumuman(PengumumanRequest $request, LayananPengumuman $layanan): RedirectResponse
    {
        return $this->berhasil($layanan->simpan($this->pengguna($request), $request->validated()));
    }

    public function perbaruiPengumuman(PengumumanRequest $request, Pengumuman $pengumuman, LayananPengumuman $layanan): RedirectResponse
    {
        return $this->berhasil($layanan->perbarui($pengumuman, $request->validated()));
    }

    public function hapusPengumuman(Pengumuman $pengumuman, LayananPengumuman $layanan): RedirectResponse
    {
        return $this->berhasil($layanan->hapus($pengumuman));
    }
}
