<?php

namespace App\Http\Controllers\Api\V1\Integrasi;

use App\Enums\Role;
use App\Http\Controllers\Api\V1\ApiController;
use App\Models\User;
use App\Services\Presensi\LayananPresensi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Baca-saja untuk Parent App (aplikasi orang tua). Parent App sendiri yang memastikan orang tua
 * hanya melihat anaknya; SiBoard hanya menerima token sistem Parent App.
 *
 * Yang sengaja TIDAK dikirim: koordinat GPS, akurasi, user agent, poligon area, catatan petugas.
 */
class ParentAppApiController extends ApiController
{
    public function __construct(private readonly LayananPresensi $presensi) {}

    /**
     * Presensi seorang siswa: hari ini + riwayat satu bulan.
     * Query: `nisn` atau `master_siswa_id` (salah satu wajib), `bulan=YYYY-MM` (bawaan bulan ini).
     */
    public function presensi(Request $request): JsonResponse
    {
        $request->validate([
            'nisn' => ['required_without:master_siswa_id', 'nullable', 'string', 'max:30'],
            'master_siswa_id' => ['required_without:nisn', 'nullable', 'integer'],
            'bulan' => ['nullable', 'date_format:Y-m'],
        ]);

        $siswa = User::query()
            ->where('role', Role::Siswa)
            ->when($request->filled('master_siswa_id'),
                fn ($q) => $q->where('master_siswa_id', $request->integer('master_siswa_id')),
                fn ($q) => $q->where('nomor_induk', $request->string('nisn')->toString()))
            ->with('penempatanAktif.kamar.gedung')
            ->first();

        if ($siswa === null) {
            return response()->json(['message' => 'Siswa tidak ditemukan di SiBoard.'], 404);
        }

        $sekarang = now();
        $kamar = $siswa->penempatanAktif?->kamar;
        $bulan = $request->string('bulan')->toString();

        return response()->json(['data' => [
            'siswa' => [
                'nama' => $siswa->name,
                'nisn' => $siswa->nomor_induk,
                'master_siswa_id' => $siswa->master_siswa_id,
                'aktif' => $siswa->is_active,
                'asrama' => $kamar?->gedung->nama,
                'kamar' => $kamar?->nama,
            ],
            'hari_ini' => array_map(fn (array $k) => [
                'sesi' => $k['nama'],
                'jam_mulai' => $k['jam_mulai'],
                'jam_selesai' => $k['jam_selesai'],
                'keadaan' => $k['keadaan'],
                'status' => $k['status'],
                'status_label' => $k['status_label'],
                'waktu_presensi' => $k['presensi']['waktu'] ?? null,
                'izin' => $k['izin']['jenis_label'] ?? null,
            ], $this->presensi->hariIni($siswa, $sekarang)),
            'riwayat' => $this->presensi->riwayat($siswa, $bulan !== '' ? $bulan : null, $sekarang),
            'diperbarui' => $sekarang->toIso8601String(),
        ]]);
    }
}
