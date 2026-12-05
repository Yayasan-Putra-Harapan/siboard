<?php

namespace App\Http\Requests\Asrama;

use App\Enums\Role;
use App\Models\User;
use App\Services\Presensi\LayananKoreksi;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Dispensasi massal: satu kegiatan resmi, satu surat tugas, banyak siswa. */
class DispensasiRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $user = $this->user();
        $bebas = $user instanceof User && LayananKoreksi::tanpaBatas($user);

        return [
            'siswa_ids' => ['required', 'array', 'min:1', 'max:500'],
            'siswa_ids.*' => ['required', 'integer', 'distinct', Rule::exists('users', 'id')->where('role', Role::Siswa->value)],
            'alasan' => ['required', 'string', 'max:1000'],
            'tujuan' => ['required', 'string', 'max:255'],
            'mulai' => ['required', 'date', ...($bebas ? [] : ['after_or_equal:'.now()->startOfDay()->subDays(LayananKoreksi::batasHari())->format('Y-m-d H:i')])],
            'rencana_kembali' => ['required', 'date', 'after:mulai'],
            'bukti' => ['required', BuktiIzin::aturan()],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...BuktiIzin::pesan(),
            'bukti.required' => 'Lampirkan foto surat tugas / undangan kegiatan.',
            'siswa_ids.required' => 'Pilih minimal satu siswa.',
            'alasan.required' => 'Nama kegiatan wajib diisi.',
            'tujuan.required' => 'Tempat kegiatan wajib diisi.',
            'mulai.after_or_equal' => 'Dispensasi susulan paling lambat H+'.LayananKoreksi::batasHari().'. Untuk tanggal sebelumnya, hubungi pengelola asrama.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['alasan' => 'nama kegiatan', 'tujuan' => 'tempat', 'rencana_kembali' => 'selesai'];
    }
}
