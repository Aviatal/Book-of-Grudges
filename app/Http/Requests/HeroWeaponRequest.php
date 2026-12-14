<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class HeroWeaponRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'weaponId' => ['required', 'integer', 'exists:weapons,id'],
            'additionalWeaponName' => ['nullable', 'string', 'max:255'],
            'damageBonus' => ['sometimes', 'required', 'integer', 'between:-10,10'],
        ];
    }
}
