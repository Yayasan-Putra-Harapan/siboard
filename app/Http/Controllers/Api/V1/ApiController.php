<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Dasar controller REST API v1 (token Sanctum). Dipakai aplikasi mobile, Parent App, dan sistem lain.
 */
abstract class ApiController extends Controller
{
    /**
     * Respons standar untuk aksi yang mengubah data: {"message": "...", "data": {...}}.
     * Klien menampilkan `message` sebagai notifikasi.
     */
    protected function pesan(string $pesan, ?JsonResource $data = null, int $status = 200): JsonResponse
    {
        return response()->json(array_filter([
            'message' => $pesan,
            'data' => $data,
        ], fn ($v) => $v !== null), $status);
    }
}
