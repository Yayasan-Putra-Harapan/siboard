<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Autentikasi sistem-ke-sistem untuk aplikasi yayasan lain (mis. Parent App): token statis dari
 * config/integrasi.php, dibandingkan dengan waktu konstan. Bukan akun pengguna SiBoard.
 *
 * Pemakaian: ->middleware('integrasi:parent_app')
 */
class TokenIntegrasi
{
    public function handle(Request $request, Closure $next, string $aplikasi): Response
    {
        /** @var list<string> $token */
        $token = (array) config("integrasi.{$aplikasi}.token", []);
        if ($token === []) {
            return response()->json(['message' => 'Integrasi ini belum diaktifkan di SiBoard.'], 503);
        }

        $dikirim = (string) $request->bearerToken();
        foreach ($token as $t) {
            if ($dikirim !== '' && hash_equals($t, $dikirim)) {
                return $next($request);
            }
        }

        return response()->json(['message' => 'Token integrasi tidak valid.'], 401);
    }
}
