<?php

namespace App\Http\Requests\Master;

use Illuminate\Foundation\Http\FormRequest;

/** Body: {"poligon": [[lat, lng], ...]}; array kosong menghapus area. */
class AreaGedungRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'poligon' => ['present', 'array'],
            'poligon.*' => ['array', 'size:2'],
            'poligon.*.0' => ['required', 'numeric', 'between:-90,90'],
            'poligon.*.1' => ['required', 'numeric', 'between:-180,180'],
        ];
    }

    /**
     * @return array<int, array<int, float|int|string>>
     */
    public function titik(): array
    {
        /** @var array<int, array<int, float|int|string>> $mentah */
        $mentah = $this->input('poligon', []);

        return $mentah;
    }
}
