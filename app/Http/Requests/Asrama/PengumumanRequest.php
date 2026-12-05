<?php

namespace App\Http\Requests\Asrama;

use App\Enums\Role;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PengumumanRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'judul' => ['required', 'string', 'max:255'],
            'isi' => ['required', 'string', 'max:5000'],
            'target_role' => ['array'],
            'target_role.*' => [Rule::enum(Role::class)],
            'disematkan' => ['required', 'boolean'],
            'terbitkan' => ['required', 'boolean'],
        ];
    }
}
