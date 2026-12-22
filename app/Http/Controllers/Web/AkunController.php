<?php

namespace App\Http\Controllers\Web;

use App\Http\Requests\Akun\KataSandiRequest;
use App\Http\Requests\Akun\LoginRequest;
use App\Http\Requests\Akun\ProfilRequest;
use App\Services\Akun\LayananAkun;
use App\Services\LayananDasbor;
use App\Services\MasterData\MasterDataTidakTersedia;
use App\Services\MasterData\ProfilMasterPengguna;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Login/logout (sesi), dasbor, dan pengaturan akun sendiri.
 */
class AkunController extends WebController
{
    public function __construct(private readonly LayananAkun $akun) {}

    public function beranda(): Response
    {
        return Inertia::render('Landing');
    }

    public function halamanLogin(): Response
    {
        return Inertia::render('Auth/Login');
    }

    public function login(LoginRequest $request): RedirectResponse
    {
        try {
            $user = $this->akun->periksaLogin((string) $request->validated('login'), (string) $request->validated('password'));
        } catch (MasterDataTidakTersedia $e) {
            report($e);

            throw ValidationException::withMessages([
                'login' => 'Server Master Data sedang tidak dapat dihubungi, jadi login belum bisa diperiksa. Coba lagi beberapa saat lagi.',
            ]);
        }

        Auth::guard('web')->login($user, $request->boolean('ingat'));
        $request->session()->regenerate();

        return redirect()->intended(route('dasbor'));
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('beranda');
    }

    public function dasbor(Request $request, LayananDasbor $dasbor): Response
    {
        return Inertia::render('Dasbor', ['dasbor' => $dasbor->untuk($this->pengguna($request))]);
    }

    public function profil(Request $request, ProfilMasterPengguna $master): Response
    {
        return Inertia::render('Pengaturan/Profil', [
            'master' => Inertia::defer(fn () => $master->untuk($this->pengguna($request))),
        ]);
    }

    public function simpanProfil(ProfilRequest $request): RedirectResponse
    {
        return $this->berhasil($this->akun->perbaruiProfil($this->pengguna($request), $request->validated()));
    }

    public function kataSandi(): Response
    {
        return Inertia::render('Pengaturan/KataSandi');
    }

    /** Ganti kata sandi; sesi & token di perangkat lain dicabut. */
    public function simpanKataSandi(KataSandiRequest $request): RedirectResponse
    {
        $user = $this->pengguna($request);
        $this->akun->gantiKataSandi($user, (string) $request->validated('kata_sandi_lama'), (string) $request->validated('password'));
        $this->akun->keluarkanPerangkatLain($user, null, $request->session()->getId());

        return $this->berhasil('Kata sandi diganti. Perangkat lain telah dikeluarkan.');
    }

    public function tampilan(): Response
    {
        return Inertia::render('Pengaturan/Tampilan');
    }
}
