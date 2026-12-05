<?php

namespace App\Http\Requests\Asrama;

use App\Enums\JenisIzin;
use App\Models\Izin;
use App\Models\User;
use App\Services\Presensi\LayananKoreksi;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Ubah izin yang masih menunggu persetujuan. Siswa pemilik izin tidak bisa diganti. Foto boleh
 * dikosongkan (foto lama dipakai), kecuali izinnya belum punya foto sama sekali.
 */
class IzinUbahRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $izin = $this->route('izin');
        $punyaBukti = $izin instanceof Izin && $izin->bukti_path !== null;
        $bukti = BuktiIzin::aturan();

        return [
            'siswa_id' => ['prohibited'],
            'jenis' => ['required', Rule::in(array_map(fn (JenisIzin $j) => $j->value, JenisIzin::untukPengajuan()))],
            'alasan' => ['required', 'string', 'max:1000'],
            'tujuan' => ['required', 'string', 'max:255'],
            // Penjemput hanya ditanyakan (dan wajib) untuk izin pulang.
            'penjemput' => ['nullable', 'required_if:jenis,pulang', 'string', 'max:255'],
            // Izin susulan (mulai di masa lalu) paling lambat H+n; admin & pengelola tidak dibatasi.
            'mulai' => ['required', 'date', ...$this->batasSusulan()],
            'rencana_kembali' => ['required', 'date', 'after:mulai'],
            'bukti' => $punyaBukti ? ['nullable', $bukti] : ['required', $bukti],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...BuktiIzin::pesan(),
            'tujuan.required' => 'Tujuan wajib diisi.',
            'mulai.after_or_equal' => 'Izin susulan paling lambat H+'.LayananKoreksi::batasHari().'. Untuk tanggal sebelumnya, hubungi pengelola asrama.',
            'penjemput.required_if' => 'Penjemput wajib diisi untuk izin pulang.',
        ];
    }

    /** @return list<string> */
    private function batasSusulan(): array
    {
        $user = $this->user();
        if ($user instanceof User && LayananKoreksi::tanpaBatas($user)) {
            return [];
        }

        return ['after_or_equal:'.now()->startOfDay()->subDays(LayananKoreksi::batasHari())->format('Y-m-d H:i')];
    }
}
