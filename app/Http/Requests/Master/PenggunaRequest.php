<?php

namespace App\Http\Requests\Master;

use App\Enums\Role;
use App\Models\User;
use App\Support\KolomMaster;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\Validator;

/**
 * Tambah akun lokal / ubah pengguna.
 *
 * Kategori presensi tidak diterima dari formulir: mengikuti peran (hanya siswa yang presensi di SiBoard).
 * Akun Master Data: hanya `role` yang diterima; kolom identitas, kontak, status
 * aktif, dan kata sandi ditolak bila diubah. Akun lokal: formulir lengkap, tidak boleh berperan siswa.
 */
class PenggunaRequest extends FormRequest
{
    public function pengguna(): User
    {
        $pengguna = $this->route('pengguna');

        return $pengguna instanceof User ? $pengguna : new User;
    }

    protected function prepareForValidation(): void
    {
        if ($this->filled('email') && ! $this->pengguna()->dariMaster()) {
            $this->merge(['email' => Str::lower((string) $this->input('email'))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return $this->pengguna()->dariMaster() ? $this->aturanAkunMaster() : $this->aturanAkunLokal();
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $siswaMaster = $this->pengguna()->master_siswa_id !== null;

        return [
            'role.in' => $siswaMaster
                ? 'Akun siswa dari Master Data hanya bisa berperan siswa.'
                : 'Peran guru, karyawan, dan musyrif mengikuti Master Data. Di SiBoard pegawai hanya bisa dijadikan pengelola atau admin.',
            'role.not_in' => 'Akun siswa berasal dari Master Data. Tambahkan siswa di Master Data, lalu jalankan sinkronisasi.',
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            $pengguna = $this->pengguna();

            foreach (KolomMaster::perubahan($this->all(), $pengguna, $pengguna->kolomTerkunci()) as $kolom => $pesan) {
                $validator->errors()->add($kolom, $pesan);
            }
        }];
    }

    /**
     * @return array<string, mixed>
     */
    private function aturanAkunMaster(): array
    {
        $pengguna = $this->pengguna();

        return [
            'role' => ['required', Rule::in(array_map(fn (Role $r) => $r->value, $pengguna->peranYangBoleh()))],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function aturanAkunLokal(): array
    {
        $pengguna = $this->pengguna();
        $bolehSiswa = in_array(Role::Siswa, $pengguna->peranYangBoleh(), true);

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($pengguna)],
            'role' => ['required', Rule::enum(Role::class), $bolehSiswa ? 'string' : Rule::notIn([Role::Siswa->value])],
            'nomor_induk' => ['nullable', 'string', 'max:30', Rule::unique('users', 'nomor_induk')->ignore($pengguna)],
            'jenis_kelamin' => ['nullable', Rule::in(['L', 'P'])],
            'no_hp' => ['nullable', 'string', 'max:25'],
            'is_active' => ['required', 'boolean'],
            'password' => [$pengguna->exists ? 'nullable' : 'required', 'string', Password::defaults()],
        ];
    }
}
