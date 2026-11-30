<?php

namespace App\Http\Requests\User;

use Illuminate\Foundation\Http\FormRequest;

class AssignSucursalesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->isSuperAdmin();
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'sucursal_ids' => ['required', 'array'],
            'sucursal_ids.*' => ['integer', 'exists:sucursales,id'],
        ];
    }
}
