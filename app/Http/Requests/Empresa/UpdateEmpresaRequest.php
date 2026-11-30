<?php

namespace App\Http\Requests\Empresa;

use App\DTOs\Empresa\UpdateEmpresaDTO;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateEmpresaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->puedeGestionarEmpresa($this->route('empresa'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'nombre' => ['required', 'string', 'max:200'],
            'razon_social' => ['nullable', 'string', 'max:200'],
            'ruc' => ['required', 'string', 'max:20', Rule::unique('empresas', 'ruc')->ignore($this->route('empresa'))],
            'direccion' => ['nullable', 'string'],
            'telefono' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:100'],
            'moneda_principal' => ['nullable', 'string', 'max:3'],
            'is_active' => ['boolean'],
        ];
    }

    public function toDTO(): UpdateEmpresaDTO
    {
        return UpdateEmpresaDTO::from($this->validated());
    }
}
