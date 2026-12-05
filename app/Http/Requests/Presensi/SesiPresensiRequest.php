<?php

namespace App\Http\Requests\Presensi;

use App\Enums\KategoriPresensi;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Tambah / ubah sesi presensi. Jam memakai format 24 jam "HH:MM" (detik dari klien dibuang).
 * Bentrok jadwal dengan sesi lain diperiksa di LayananSesiPresensi.
 */
class SesiPresensiRequest extends FormRequest
{
    private const KOLOM_JAM = ['jam_mulai', 'jam_selesai', 'batas_tepat_waktu'];

    protected function prepareForValidation(): void
    {
        $jam = [];
        foreach (self::KOLOM_JAM as $kolom) {
            $nilai = $this->input($kolom);
            // "4:15" atau "04:15:00" (sebagian browser/klien API) → "04:15".
            if (is_string($nilai) && preg_match('/^(\d{1,2})[:.](\d{2})(?::\d{2})?$/', trim($nilai), $m) === 1) {
                $jam[$kolom] = sprintf('%02d:%s', (int) $m[1], $m[2]);
            }
        }

        $this->merge($jam);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'nama' => ['required', 'string', 'max:100'],
            // Hanya siswa asrama; boleh dikosongkan (bawaan ["siswa"]). Presensi pegawai ada di aplikasi lain.
            'kategori' => ['sometimes', 'array', 'min:1'],
            'kategori.*' => ['required', 'distinct', Rule::enum(KategoriPresensi::class)],
            'hari' => ['required', 'array', 'min:1'],
            'hari.*' => ['required', 'integer', 'between:1,7', 'distinct'],
            'jam_mulai' => ['required', 'date_format:H:i'],
            'jam_selesai' => ['required', 'date_format:H:i', 'after:jam_mulai'],
            'batas_tepat_waktu' => ['nullable', 'date_format:H:i', 'after_or_equal:jam_mulai', 'before:jam_selesai'],
            'peruntukan' => ['nullable', Rule::in(['L', 'P'])],
            'gedung_ids' => ['required', 'array', 'min:1'],
            'gedung_ids.*' => ['required', 'integer', 'distinct', Rule::exists('gedung', 'id')],
            'keterangan' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'kategori.*.enum' => 'Sesi presensi SiBoard hanya untuk siswa asrama. Presensi guru & karyawan ada di aplikasi Presensi Pegawai.',
            'hari.required' => 'Pilih minimal satu hari.',
            'jam_selesai.after' => 'Jam tutup harus setelah jam buka (sesi tidak boleh melewati tengah malam).',
            'batas_tepat_waktu.after_or_equal' => 'Batas tepat waktu harus di dalam jendela sesi.',
            'batas_tepat_waktu.before' => 'Batas tepat waktu harus sebelum jam tutup.',
            'gedung_ids.required' => 'Pilih minimal satu lokasi (gedung) tempat presensi sah.',
            '*.date_format' => 'Format jam harus HH:MM (24 jam), mis. 06:30.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'nama' => 'nama sesi',
            'kategori' => 'peserta',
            'kategori.*' => 'peserta',
            'hari.*' => 'hari',
            'jam_mulai' => 'jam buka',
            'jam_selesai' => 'jam tutup',
            'batas_tepat_waktu' => 'batas tepat waktu',
            'gedung_ids' => 'lokasi',
            'gedung_ids.*' => 'lokasi',
        ];
    }
}
