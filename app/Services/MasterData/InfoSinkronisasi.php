<?php

namespace App\Services\MasterData;

use App\Enums\StatusSinkronisasi;
use App\Http\Resources\RiwayatSinkronisasiResource;
use App\Models\RiwayatSinkronisasi;
use App\Models\User;

/** Status koneksi & riwayat sinkronisasi Master Data untuk admin. */
final class InfoSinkronisasi
{
    public function __construct(private readonly Sinkronisasi $sinkronisasi) {}

    /**
     * @return array{data: array<mixed>, meta: array<string, mixed>}
     */
    public function ringkas(int $jumlahRiwayat = 20): array
    {
        $riwayat = RiwayatSinkronisasi::query()
            ->with('pemicuPengguna:id,name')
            ->orderByDesc('mulai_at')
            ->orderByDesc('id')
            ->limit($jumlahRiwayat)
            ->get();

        $terakhirSukses = RiwayatSinkronisasi::query()
            ->where('status', StatusSinkronisasi::Sukses)
            ->latest('selesai_at')
            ->first()
            ?->selesai_at;

        return [
            'data' => RiwayatSinkronisasiResource::collection($riwayat)->resolve(),
            'meta' => [
                'sumber' => config('master_data.driver') === 'fake' ? 'fake' : 'http',
                // Hanya host, tanpa token.
                'server' => parse_url((string) config('master_data.url'), PHP_URL_HOST) ?: null,
                'token_terpasang' => filled(config('master_data.token')),
                'jadwal' => config('master_data.jadwal'),
                'cakupan' => config('master_data.cakupan'),
                'berjalan' => $this->sinkronisasi->sedangBerjalan(),
                'terakhir_sukses_at' => $terakhirSukses?->toIso8601String(),
                'jumlah' => [
                    'pengguna_master' => User::query()->whereNotNull('master_user_id')->count(),
                    'pengguna_lokal' => User::query()->whereNull('master_user_id')->count(),
                ],
            ],
        ];
    }
}
