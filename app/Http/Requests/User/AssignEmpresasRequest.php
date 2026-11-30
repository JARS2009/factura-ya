<?php

namespace App\Http\Requests\User;

use Illuminate\Foundation\Http\FormRequest;

class AssignEmpresasRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->isSuperAdmin();
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'empresa_ids' => ['required', 'array'],
            'empresa_ids.*' => ['integer', 'exists:empresas,id'],
        ];
    }
}
