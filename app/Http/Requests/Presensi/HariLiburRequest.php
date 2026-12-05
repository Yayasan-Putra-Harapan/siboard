<?php

namespace App\Http\Requests\Presensi;

use App\Enums\KategoriPresensi;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class HariLiburRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'mulai' => ['required', 'date_format:Y-m-d'],
            'selesai' => ['required', 'date_format:Y-m-d', 'after_or_equal:mulai'],
            'keterangan' => ['required', 'string', 'max:255'],
            // Hanya siswa asrama; boleh dikosongkan (bawaan ["siswa"]).
            'kategori' => ['sometimes', 'array', 'min:1'],
            'kategori.*' => ['required', 'distinct', Rule::enum(KategoriPresensi::class)],
        ];
    }

    /**
     * @return list<\Closure(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $v) {
                $mulai = strtotime((string) $this->input('mulai'));
                $selesai = strtotime((string) $this->input('selesai'));
                if ($mulai !== false && $selesai !== false && ($selesai - $mulai) / 86400 > 120) {
                    $v->errors()->add('selesai', 'Satu hari libur paling lama 120 hari. Pecah menjadi beberapa libur.');
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'selesai.after_or_equal' => 'Tanggal selesai tidak boleh sebelum tanggal mulai.',
            'kategori.*.enum' => 'Hari libur SiBoard hanya untuk siswa asrama. Libur guru & karyawan diatur di aplikasi Presensi Pegawai.',
        ];
    }
}
