<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Http\Controllers\Web\SsoController;
use App\Models\User;
use App\Services\Sso\KlienSso;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\TiruMasterData;
use Tests\Concerns\TiruSso;
use Tests\TestCase;

/**
 * Login lewat portal SSO yayasan (OpenID Connect): /auth/sso → portal → /auth/callback.
 */
class SsoTest extends TestCase
{
    use RefreshDatabase, TiruMasterData, TiruSso;

    private const GAGAL_DIPROSES = 'Login lewat akun yayasan gagal diproses. Coba lagi beberapa saat lagi.';

    protected function setUp(): void
    {
        parent::setUp();
        $this->aktifkanSso();
    }

    public function test_tombol_sso_hanya_ada_bila_client_dikonfigurasi(): void
    {
        $this->get('/login')->assertInertia(fn (AssertableInertia $p) => $p->component('Auth/Login')->where('sso', true));

        config(['sso.client_secret' => null]);

        $this->get('/login')->assertInertia(fn (AssertableInertia $p) => $p->where('sso', false));
        $this->get('/auth/sso')->assertNotFound();
        $this->get('/auth/callback?code=x&state=y')->assertNotFound();
    }

    public function test_masuk_mengarahkan_ke_portal_sso_dengan_state_nonce_dan_pkce(): void
    {
        $alamat = (string) $this->get('/auth/sso?ingat=1')->assertRedirect()->headers->get('Location');

        $this->assertStringStartsWith('https://sso.test/oauth/authorize?', $alamat);
        parse_str((string) parse_url($alamat, PHP_URL_QUERY), $q);
        $sesi = session(SsoController::SESI_PERMINTAAN);

        $this->assertSame('code', $q['response_type']);
        $this->assertSame('client-uji', $q['client_id']);
        $this->assertSame('https://aplikasi.test/auth/callback', $q['redirect_uri']);
        $this->assertSame('openid profile email mdm', $q['scope']);
        $this->assertSame($sesi['state'], $q['state']);
        $this->assertSame($sesi['nonce'], $q['nonce']);
        $this->assertSame('S256', $q['code_challenge_method']);
        $this->assertSame(KlienSso::tantangan($sesi['verifier']), $q['code_challenge']);
        $this->assertSame(64, strlen($sesi['verifier']));
        $this->assertTrue($sesi['ingat']);
    }

    public function test_siswa_asrama_masuk_lewat_sso_dan_akunnya_disalin_dari_master_data(): void
    {
        $this->tiruAkunMaster($this->akunSiswaMaster(500, ['nisn' => '0091234501', 'nama_lengkap' => 'Muhammad Rizki']));
        $this->tiruPortalSso($this->idToken(['sub' => '500']));

        $this->withSession($this->sesiSso())
            ->get('/auth/callback?code=kode-uji&state=state-uji')
            ->assertRedirect('/dasbor');

        $user = User::query()->where('master_user_id', 500)->sole();
        $this->assertAuthenticatedAs($user);
        $this->assertSame(Role::Siswa, $user->role);
        $this->assertSame(5500, $user->master_siswa_id);
        $this->assertSame('0091234501', $user->nomor_induk);
        $this->assertNull($user->password);
        $this->assertTrue(session(SsoController::SESI_MASUK_SSO));
        $this->assertNull(session(SsoController::SESI_PERMINTAAN), 'state hanya boleh dipakai sekali');

        Http::assertSent(fn (Request $r) => $r->url() === 'https://sso.test/oauth/token'
            && $r['grant_type'] === 'authorization_code'
            && $r['code'] === 'kode-uji'
            && $r['client_id'] === 'client-uji'
            && $r['client_secret'] === 'rahasia-client-uji'
            && $r['redirect_uri'] === 'https://aplikasi.test/auth/callback'
            && $r['code_verifier'] === str_repeat('v', 64));
        // Akun diambil dengan token layanan SiBoard, bukan token pengguna.
        Http::assertSent(fn (Request $r) => $r->url() === 'https://mdm.test/api/v1/users/500'
            && $r->hasHeader('Authorization', 'Bearer token-siboard-uji'));
    }

    public function test_kembali_ke_halaman_yang_tadi_diminta(): void
    {
        $this->get('/asrama/izin')->assertRedirect('/login');

        $this->tiruAkunMaster($this->akunSiswaMaster(500));
        $this->tiruPortalSso($this->idToken());

        $this->withSession($this->sesiSso())
            ->get('/auth/callback?code=kode-uji&state=state-uji')
            ->assertRedirect('/asrama/izin');
    }

    public function test_state_tidak_cocok_atau_tanpa_sesi_ditolak_tanpa_menukar_kode(): void
    {
        Http::fake();
        $pesan = 'Sesi login sudah kedaluwarsa atau tidak cocok. Silakan ulangi masuk dengan akun yayasan.';

        $this->withSession($this->sesiSso())
            ->get('/auth/callback?code=kode-uji&state=state-palsu')
            ->assertRedirect('/login')
            ->assertSessionHasErrors(['sso' => $pesan]);

        $this->get('/auth/callback?code=kode-uji&state=state-uji')->assertSessionHasErrors(['sso' => $pesan]);

        $this->assertGuest();
        Http::assertNothingSent();
    }

    /** @return array<string, array{array<string, mixed>, 1?: string}> */
    public static function tokenTidakSah(): array
    {
        return [
            'aplikasi lain (aud)' => [['aud' => 'client-lain']],
            'penerbit lain (iss)' => [['iss' => 'https://sso-palsu.test']],
            'nonce lain (replay)' => [['nonce' => 'nonce-lain']],
            'tanpa nonce' => [['nonce' => null]],
            'tanpa exp' => [['exp' => null]],
            'sub bukan angka' => [['sub' => 'admin']],
            'ditandatangani kunci lain' => [[], 'lain'],
        ];
    }

    /** @param  array<string, mixed>  $klaim */
    #[DataProvider('tokenTidakSah')]
    public function test_id_token_tidak_sah_ditolak(array $klaim, string $kunci = 'utama'): void
    {
        $this->tiruAkunMaster($this->akunSiswaMaster(500));
        $this->tiruPortalSso($this->idToken($klaim, $kunci));

        $this->withSession($this->sesiSso())
            ->get('/auth/callback?code=kode-uji&state=state-uji')
            ->assertRedirect('/login')
            ->assertSessionHasErrors(['sso' => self::GAGAL_DIPROSES]);

        $this->assertGuest();
        $this->assertSame(0, User::query()->count());
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'mdm.test'));
    }

    public function test_id_token_kedaluwarsa_ditolak_dengan_toleransi_jam_satu_menit(): void
    {
        $this->tiruAkunMaster($this->akunSiswaMaster(500));

        // Lewat 30 detik: masih dalam toleransi selisih jam.
        $this->tiruPortalSso($this->idToken(['iat' => now()->subMinutes(16)->getTimestamp(), 'exp' => now()->subSeconds(30)->getTimestamp()]));
        $this->withSession($this->sesiSso())->get('/auth/callback?code=a&state=state-uji')->assertRedirect('/dasbor');
        $this->post('/logout');

        $this->tiruPortalSso($this->idToken(['iat' => now()->subMinutes(20)->getTimestamp(), 'exp' => now()->subMinutes(5)->getTimestamp()]));
        $this->withSession($this->sesiSso())->get('/auth/callback?code=b&state=state-uji')
            ->assertSessionHasErrors(['sso' => self::GAGAL_DIPROSES]);
        $this->assertGuest();
    }

    public function test_kunci_sso_dirotasi_jwks_diambil_ulang_sekali(): void
    {
        // Cache masih menyimpan kunci lama; token baru ditandatangani kunci baru.
        Cache::put('sso:jwks', $this->jwks(['lama']), 3600);
        $this->tiruAkunMaster($this->akunSiswaMaster(500));
        $this->tiruPortalSso($this->idToken(kunci: 'baru'), $this->jwks(['baru']));

        $this->withSession($this->sesiSso())
            ->get('/auth/callback?code=kode-uji&state=state-uji')
            ->assertRedirect('/dasbor');

        $this->assertAuthenticated();
        Http::assertSentCount(3); // token, JWKS (diambil ulang), users/500
        $this->assertSame($this->jwks(['baru']), Cache::get('sso:jwks'));
    }

    public function test_jwks_yang_tidak_bisa_dibaca_tidak_disimpan_di_cache(): void
    {
        $this->tiruAkunMaster($this->akunSiswaMaster(500));
        $this->tiruPortalSso($this->idToken(), ['keys' => [['kty' => 'tidak-dikenal']]]);

        $this->withSession($this->sesiSso())
            ->get('/auth/callback?code=kode-uji&state=state-uji')
            ->assertSessionHasErrors(['sso' => self::GAGAL_DIPROSES]);
        $this->assertNull(Cache::get('sso:jwks'));

        // Portal sudah membetulkan JWKS-nya: login berikutnya langsung berhasil, tidak tertahan cache.
        $this->tiruPortalSso($this->idToken());

        $this->withSession($this->sesiSso())
            ->get('/auth/callback?code=kode-uji&state=state-uji')
            ->assertRedirect('/dasbor');
    }

    public function test_token_dengan_kid_memakai_kunci_yang_sesuai(): void
    {
        $this->tiruAkunMaster($this->akunSiswaMaster(500));
        $this->tiruPortalSso(
            $this->idToken(kunci: 'baru', kid: 'kunci-2'),
            $this->jwks(['lama', 'baru'], ['lama' => 'kunci-1', 'baru' => 'kunci-2']),
        );

        $this->withSession($this->sesiSso())
            ->get('/auth/callback?code=kode-uji&state=state-uji')
            ->assertRedirect('/dasbor');
    }

    public function test_akun_di_luar_cakupan_siboard_ditolak(): void
    {
        $this->tiruAkunMaster($this->akunSiswaMaster(600, unit: 'SMA'));
        $this->tiruPortalSso($this->idToken(['sub' => '600']));

        $this->withSession($this->sesiSso())
            ->get('/auth/callback?code=kode-uji&state=state-uji')
            ->assertSessionHasErrors(['sso' => 'Akun Anda terdaftar di Master Data, tetapi tidak termasuk pengguna SiBoard (siswa asrama, guru, atau karyawan).']);

        $this->assertGuest();
        $this->assertSame(0, User::query()->count());
    }

    public function test_akun_nonaktif_atau_terhapus_di_master_data_ditolak(): void
    {
        $nonaktif = 'Akun Anda berstatus non-aktif di Master Data. Hubungi admin yayasan.';
        $this->tiruAkunMaster($this->akunSiswaMaster(500, akun: ['is_aktif' => false]));

        $this->tiruPortalSso($this->idToken(['sub' => '500']));
        $this->withSession($this->sesiSso())->get('/auth/callback?code=a&state=state-uji')
            ->assertSessionHasErrors(['sso' => $nonaktif]);

        // Klaim is_aktif=false dari SSO langsung ditolak, tanpa bertanya ke Master Data.
        $this->tiruPortalSso($this->idToken(['sub' => '502', 'is_aktif' => false]));
        $this->withSession($this->sesiSso())->get('/auth/callback?code=b&state=state-uji')
            ->assertSessionHasErrors(['sso' => $nonaktif]);
        Http::assertNotSent(fn (Request $r) => str_ends_with($r->url(), 'users/502'));

        $this->tiruPortalSso($this->idToken(['sub' => '501']));
        $this->withSession($this->sesiSso())->get('/auth/callback?code=c&state=state-uji')
            ->assertSessionHasErrors(['sso' => 'Akun Anda tidak ditemukan di Master Data. Hubungi admin yayasan.']);

        $this->assertGuest();
    }

    public function test_master_data_mati_akun_yang_sudah_tersalin_tetap_bisa_masuk(): void
    {
        $siswa = User::factory()->siswa()->dariMaster(500)->create();
        Http::fake(['mdm.test/*' => Http::failedConnection()]);
        $this->tiruPortalSso($this->idToken(['sub' => '500']));

        $this->withSession($this->sesiSso())
            ->get('/auth/callback?code=kode-uji&state=state-uji')
            ->assertRedirect('/dasbor');

        $this->assertAuthenticatedAs($siswa);
    }

    public function test_master_data_mati_akun_yang_belum_tersalin_ditolak(): void
    {
        Http::fake(['mdm.test/*' => Http::failedConnection()]);
        $this->tiruPortalSso($this->idToken(['sub' => '500']));

        $this->withSession($this->sesiSso())
            ->get('/auth/callback?code=kode-uji&state=state-uji')
            ->assertSessionHasErrors(['sso' => 'Server Master Data sedang tidak dapat dihubungi, jadi akun Anda belum bisa diperiksa. Coba lagi beberapa saat lagi.']);

        $this->assertGuest();
    }

    public function test_portal_sso_membatalkan_menolak_atau_mati(): void
    {
        $this->withSession($this->sesiSso())
            ->get('/auth/callback?error=access_denied&state=state-uji')
            ->assertSessionHasErrors(['sso' => 'Login lewat akun yayasan dibatalkan.']);

        $this->withSession($this->sesiSso())
            ->get('/auth/callback?error=invalid_scope&state=state-uji')
            ->assertSessionHasErrors(['sso' => 'Portal SSO menolak permintaan login. Coba lagi beberapa saat lagi.']);

        Http::fake(['sso.test/oauth/token' => Http::response(['error' => 'invalid_grant'], 400)]);
        $this->withSession($this->sesiSso())
            ->get('/auth/callback?code=kedaluwarsa&state=state-uji')
            ->assertSessionHasErrors(['sso' => self::GAGAL_DIPROSES]);

        $this->assertGuest();
    }

    public function test_logout_setelah_masuk_lewat_sso_ikut_keluar_dari_portal_sso(): void
    {
        $siswa = User::factory()->siswa()->dariMaster(500)->create();

        $respons = $this->actingAs($siswa)
            ->withSession([SsoController::SESI_MASUK_SSO => true])
            ->post('/logout', [], ['X-Inertia' => 'true'])
            ->assertStatus(409);

        $alamat = (string) $respons->headers->get('X-Inertia-Location');
        $this->assertStringStartsWith('https://sso.test/oauth/logout?', $alamat);
        parse_str((string) parse_url($alamat, PHP_URL_QUERY), $q);
        $this->assertSame(['client_id' => 'client-uji', 'post_logout_redirect_uri' => 'https://aplikasi.test/auth/callback', 'state' => 'keluar'], $q);
        $this->assertGuest();

        // Portal SSO lalu kembali ke redirect URI tanpa code: ke beranda, sama seperti logout biasa.
        $this->get('/auth/callback?state=keluar')
            ->assertRedirect('/')
            ->assertInertiaFlash('toast', ['jenis' => 'success', 'pesan' => 'Anda sudah keluar dari akun yayasan.']);
    }

    public function test_ingat_saya_memasang_kuki_penanda_masuk_lewat_sso(): void
    {
        $this->tiruAkunMaster($this->akunSiswaMaster(500));
        $this->tiruPortalSso($this->idToken());

        $this->withSession($this->sesiSso(['ingat' => true]))
            ->get('/auth/callback?code=kode-uji&state=state-uji')
            ->assertRedirect('/dasbor')
            ->assertCookie(SsoController::KUKI_MASUK_SSO, '1')
            ->assertCookie(auth()->guard('web')->getRecallerName());
    }

    public function test_tanpa_ingat_saya_kuki_penanda_tidak_dipasang(): void
    {
        $this->tiruAkunMaster($this->akunSiswaMaster(500));
        $this->tiruPortalSso($this->idToken());

        $this->withSession($this->sesiSso())
            ->get('/auth/callback?code=kode-uji&state=state-uji')
            ->assertRedirect('/dasbor')
            ->assertCookieMissing(SsoController::KUKI_MASUK_SSO);
    }

    public function test_logout_sesi_yang_dipulihkan_ingat_saya_tetap_keluar_dari_portal_sso(): void
    {
        $siswa = User::factory()->siswa()->dariMaster(500)->create();

        // Sesi baru hasil kuki "Ingat saya": penanda sesi sudah hilang, tinggal kukinya.
        $respons = $this->actingAs($siswa)
            ->withCookie(SsoController::KUKI_MASUK_SSO, '1')
            ->post('/logout', [], ['X-Inertia' => 'true'])
            ->assertStatus(409)
            ->assertCookieExpired(SsoController::KUKI_MASUK_SSO);

        $this->assertStringStartsWith('https://sso.test/oauth/logout?', (string) $respons->headers->get('X-Inertia-Location'));
        $this->assertGuest();
    }

    public function test_logout_akun_yang_masuk_dengan_kata_sandi_tidak_ke_portal_sso(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post('/logout', [], ['X-Inertia' => 'true'])->assertRedirect('/');
        $this->assertGuest();
    }
}
