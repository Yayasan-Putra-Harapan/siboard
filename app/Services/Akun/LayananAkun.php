<?php

namespace App\Services\Akun;

use App\Exceptions\AksiDitolak;
use App\Models\User;
use App\Services\MasterData\AkunNonaktif;
use App\Services\MasterData\CerminPengguna;
use App\Services\MasterData\KredensialDitolak;
use App\Services\MasterData\MasterDataClient;
use App\Services\MasterData\MasterDataTidakTersedia;
use App\Services\MasterData\RingkasanSinkron;
use App\Support\Hasil;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Login, profil, dan kata sandi. Dipakai API (token Sanctum) dan Web (session).
 *
 * Login:
 *  1. Email cocok dengan akun lokal (bukan dari Master Data) -> kata sandi diperiksa di SiBoard.
 *  2. Selain itu -> diteruskan ke POST /auth/login Master Data. Bila diterima, akunnya disalin/diperbarui
 *     di tabel cermin. Kata sandi akun Master Data tidak pernah disimpan di SiBoard.
 */
final class LayananAkun
{
    public function __construct(
        private readonly MasterDataClient $master,
        private readonly CerminPengguna $cermin,
    ) {}

    /**
     * @throws ValidationException kredensial salah / akun nonaktif / di luar cakupan (field `login`)
     * @throws MasterDataTidakTersedia Master Data tidak bisa dihubungi
     */
    public function periksaLogin(string $login, string $password): User
    {
        $lokal = User::query()
            ->whereNull('master_user_id')
            ->where('email', Str::lower($login))
            ->first();

        $user = $lokal !== null ? $this->masukLokal($lokal, $password) : $this->masukLewatMaster($login, $password);

        if (! $user->is_active) {
            $alasan = $user->status_master !== null && ! $user->status_master->aktif() ? " ({$user->status_master->label()})" : '';

            throw ValidationException::withMessages(['login' => "Akun Anda dinonaktifkan{$alasan}. Hubungi admin yayasan."]);
        }

        return $user;
    }

    /**
     * @param  array<string, mixed>  $data  hasil ProfilRequest (kolom terkunci sudah tidak ada)
     * @return Hasil<User>
     */
    public function perbaruiProfil(User $user, array $data): Hasil
    {
        $user->update($data);

        return new Hasil('Profil diperbarui.', $user);
    }

    /**
     * @throws AksiDitolak akun Master Data
     * @throws ValidationException kata sandi lama salah
     */
    public function gantiKataSandi(User $user, string $lama, string $baru): void
    {
        if ($user->dariMaster()) {
            throw new AksiDitolak('Kata sandi akun ini dikelola Master Data. Minta admin Master Data yayasan untuk menggantinya.');
        }

        if (! Hash::check($lama, (string) $user->password)) {
            throw ValidationException::withMessages(['kata_sandi_lama' => 'Kata sandi lama salah.']);
        }

        $user->update(['password' => $baru]);
    }

    /**
     * Cabut semua token API dan sesi web lain milik pengguna, kecuali yang sedang dipakai.
     */
    public function keluarkanPerangkatLain(User $user, ?int $tokenKini = null, ?string $sesiKini = null): void
    {
        $user->tokens()->when($tokenKini !== null, fn ($q) => $q->whereKeyNot($tokenKini))->delete();

        if (config('session.driver') === 'database') {
            DB::table((string) config('session.table', 'sessions'))
                ->where('user_id', $user->id)
                ->when($sesiKini !== null, fn ($q) => $q->where('id', '!=', $sesiKini))
                ->delete();
        }
    }

    private function masukLokal(User $user, string $password): User
    {
        if (! Hash::check($password, (string) $user->password)) {
            throw $this->kredensialSalah();
        }

        return $user;
    }

    private function masukLewatMaster(string $login, string $password): User
    {
        try {
            $akun = $this->master->login($login, $password);
        } catch (KredensialDitolak) {
            throw $this->kredensialSalah();
        } catch (AkunNonaktif) {
            throw ValidationException::withMessages([
                'login' => 'Akun Anda berstatus non-aktif di Master Data. Hubungi admin yayasan.',
            ]);
        }

        $catat = new RingkasanSinkron;
        $user = $this->cermin->simpan($akun, $catat);

        if ($user === null) {
            throw ValidationException::withMessages(['login' => $catat->jumlah('konflik') > 0
                ? 'Akun Anda bentrok dengan akun lain di SiBoard (nomor induk sama). Hubungi admin asrama.'
                : 'Akun Anda terdaftar di Master Data, tetapi tidak termasuk pengguna SiBoard (siswa asrama, guru, atau karyawan).',
            ]);
        }

        return $user;
    }

    private function kredensialSalah(): ValidationException
    {
        return ValidationException::withMessages(['login' => 'Email/NISN/NIP atau kata sandi salah.']);
    }
}
