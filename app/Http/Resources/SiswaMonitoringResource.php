<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Baris daftar monitoring siswa. Butuh withSum('pelanggaran', 'poin') dan
 * withExists sedang_keluar / sedang_sakit dari SiswaController::index.
 */
class SiswaMonitoringResource extends JsonResource
{
    public function __construct(private readonly User $siswa)
    {
        parent::__construct($siswa);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $s = $this->siswa;

        return [
            ...(new SiswaRingkasResource($s))->toArray($request),
            'jenis_kelamin' => $s->jenis_kelamin,
            'is_active' => $s->is_active,
            'total_poin' => (int) $s->getAttribute('pelanggaran_sum_poin'),
            'sedang_keluar' => (bool) $s->getAttribute('sedang_keluar'),
            'sedang_sakit' => (bool) $s->getAttribute('sedang_sakit'),
        ];
    }
}
