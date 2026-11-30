<?php

namespace App\Http\Requests\Sucursal;

use App\DTOs\Sucursal\CreateSucursalDTO;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSucursalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->puedeGestionarEmpresa($this->integer('empresa_id') ?: null);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'empresa_id' => ['required', 'integer', 'exists:empresas,id'],
            'codigo' => [
                'required',
                'string',
                'max:10',
                Rule::unique('sucursales', 'codigo')
                    ->where(fn ($query) => $query->where('empresa_id', $this->input('empresa_id'))->whereNull('deleted_at')),
            ],
            'nombre' => ['required', 'string', 'max:150'],
            'direccion' => ['nullable', 'string', 'max:255'],
            'ubigeo' => ['nullable', 'digits:6'],
            'departamento' => ['nullable', 'string', 'max:100'],
            'provincia' => ['nullable', 'string', 'max:100'],
            'distrito' => ['nullable', 'string', 'max:100'],
            'urbanizacion' => ['nullable', 'string', 'max:100'],
            'cod_local' => ['nullable', 'digits:4'],
            'telefono' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:100'],
            'es_principal' => ['boolean'],
            'is_active' => ['boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'codigo.unique' => 'El código ya se encuentra registrado en una sucursal activa de esta empresa.',
            'ubigeo.digits' => 'El ubigeo debe tener exactamente 6 dígitos (ej. 150101).',
            'cod_local.digits' => 'El código de establecimiento SUNAT debe tener 4 dígitos (ej. 0000 o 0001).',
            'codigo.required' => 'El código de la sucursal es obligatorio.',
            'nombre.required' => 'El nombre de la sucursal es obligatorio.',
        ];
    }

    public function toDTO(): CreateSucursalDTO
    {
        return CreateSucursalDTO::from($this->validated());
    }
}
