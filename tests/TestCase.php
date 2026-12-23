<?php

namespace Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Test tidak boleh memanggil Master Data (atau layanan lain) sungguhan; semua lewat Http::fake().
        Http::preventStrayRequests();

        // Halaman dirender tanpa public/build (CI backend tidak menjalankan npm run build).
        $this->withoutVite();
    }

    /** Autentikasi sebagai pengguna untuk request API berikutnya (token Sanctum tiruan). */
    protected function masukSebagai(User $user): static
    {
        Sanctum::actingAs($user);

        return $this;
    }
}
