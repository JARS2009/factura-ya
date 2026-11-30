<?php

namespace App\Http\Requests\Sucursal;

use App\DTOs\Sucursal\UpdateSucursalDTO;
use App\Models\Sucursal;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSucursalRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Debe poder gestionar tanto la empresa actual de la sucursal como la de destino.
        $sucursal = $this->route('sucursal');

        return $sucursal instanceof Sucursal
            && $this->user()->puedeGestionarEmpresa($sucursal->empresa_id)
            && $this->user()->puedeGestionarEmpresa($this->integer('empresa_id') ?: null);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'empresa_id' => ['required', 'integer', 'exists:empresas,id'],
            // Único por empresa (incluye las eliminadas: el índice de la base también las cuenta)
            'codigo' => [
                'required',
                'string',
                'max:10',
                Rule::unique('sucursales', 'codigo')
                    ->ignore($this->route('sucursal'))
                    ->where(fn ($query) => $query->where('empresa_id', $this->input('empresa_id'))),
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
            'codigo.unique' => 'El código ya se encuentra registrado en otra sucursal de esta empresa (puede estar eliminada).',
            'ubigeo.digits' => 'El ubigeo debe tener exactamente 6 dígitos (ej. 150101).',
            'cod_local.digits' => 'El código de establecimiento SUNAT debe tener 4 dígitos (ej. 0000 o 0001).',
            'codigo.required' => 'El código de la sucursal es obligatorio.',
            'nombre.required' => 'El nombre de la sucursal es obligatorio.',
        ];
    }

    public function toDTO(): UpdateSucursalDTO
    {
        return UpdateSucursalDTO::from($this->validated());
    }
}
