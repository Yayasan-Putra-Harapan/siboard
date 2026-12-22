<?php

namespace App\Providers;

use App\Enums\KategoriPresensi;
use App\Enums\Role;
use App\Models\User;
use App\Services\MasterData\FakeMasterDataClient;
use App\Services\MasterData\HttpMasterDataClient;
use App\Services\MasterData\MasterDataClient;
use App\Services\Sso\KlienSso;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\Response;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use RuntimeException;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(MasterDataClient::class, function (): MasterDataClient {
            if (config('master_data.driver') === 'fake') {
                // Fixture menerima kata sandi yang sama untuk semua akun; jangan pernah aktif di produksi.
                if ($this->app->isProduction()) {
                    throw new RuntimeException('MDM_DRIVER=fake tidak boleh dipakai di produksi. Gunakan MDM_DRIVER=http.');
                }

                return new FakeMasterDataClient(
                    (string) config('master_data.fixtures'),
                    (string) config('master_data.fake_password'),
                );
            }

            $token = config('master_data.token');

            return new HttpMasterDataClient(
                url: (string) config('master_data.url'),
                token: is_string($token) ? $token : null,
                timeout: (int) config('master_data.timeout'),
                perHalaman: (int) config('master_data.per_halaman'),
                namaPerangkat: (string) config('master_data.nama_perangkat'),
            );
        });

        $this->app->bind(KlienSso::class, fn (): KlienSso => KlienSso::dariConfig((array) config('sso')));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureGates();
        $this->configureRateLimiting();
    }

    /**
     * Login dibatasi 5 percobaan per menit per kombinasi identitas (email/NISN/NIP) + IP.
     * Field lama `email` masih diterima sebagai identitas.
     */
    protected function configureRateLimiting(): void
    {
        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(5)->by(
            Str::lower(trim((string) ($request->input('login') ?? $request->input('email')))).'|'.$request->ip(),
        ));
    }

    /**
     * Tiga tingkat akses yang dipakai route (middleware role:...) dan klien (field `can` di /auth/me).
     */
    protected function configureGates(): void
    {
        Gate::define('kelola-pengguna', fn (User $user) => $user->punyaRole(Role::Admin));
        Gate::define('kelola-asrama', fn (User $user) => $user->punyaRole(Role::Admin, Role::Pengelola));
        Gate::define('petugas-asrama', fn (User $user) => $user->role->petugasAsrama());
        // Presensi mandiri hanya untuk siswa asrama. Guru & karyawan presensi di aplikasi Presensi Pegawai.
        Gate::define('presensi-mandiri', fn (User $user) => $user->kategori === KategoriPresensi::Siswa
            ? Response::allow()
            : Response::deny('Presensi di SiBoard khusus siswa asrama. Guru & karyawan presensi lewat aplikasi Presensi Pegawai.'));
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
