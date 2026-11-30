<?php

namespace App\Http\Requests\Empresa;

use App\DTOs\Empresa\CreateEmpresaDTO;
use Illuminate\Foundation\Http\FormRequest;

class StoreEmpresaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->isSuperAdmin();
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'nombre' => ['required', 'string', 'max:200'],
            'razon_social' => ['nullable', 'string', 'max:200'],
            'ruc' => ['required', 'string', 'max:20'],
            'direccion' => ['nullable', 'string'],
            'telefono' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:100'],
            'moneda_principal' => ['nullable', 'string', 'max:3'],
            'is_active' => ['boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'ruc.required' => 'El RUC / Identificación es obligatorio.',
            'nombre.required' => 'El nombre comercial es obligatorio.',
        ];
    }

    public function toDTO(): CreateEmpresaDTO
    {
        return CreateEmpresaDTO::from($this->validated());
    }
}
