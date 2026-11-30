<?php

declare(strict_types=1);

namespace App\Http\Requests\Serie;

use App\DTOs\Serie\CreateSerieDTO;
use App\Models\Serie;
use App\Models\Sucursal;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSerieRequest extends FormRequest
{
    public function authorize(): bool
    {
        $sucursal = $this->route('sucursal');

        return $sucursal instanceof Sucursal && $this->user()->puedeGestionarEmpresa($sucursal->empresa_id);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        /** @var Sucursal|null $sucursal */
        $sucursal = $this->route('sucursal');

        return [
            'tipo_documento' => ['required', 'string', Rule::in(Serie::TIPOS_COMPROBANTE)],
            'codigo_serie' => [
                'required',
                'string',
                'max:10',
                Rule::unique('series')->where(fn ($q) => $q->where('sucursal_id', $sucursal?->id)
                    ->where('tipo_documento', $this->input('tipo_documento'))
                ),
            ],
            'numero_actual' => ['required', 'integer', 'min:1'],
            'estado' => ['nullable', 'in:activo,inactivo'],
            'imprimir_automatico' => ['nullable', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'codigo_serie.unique' => 'Ya existe una serie con este código para el mismo tipo de documento en esta sucursal.',
        ];
    }

    public function toDTO(): CreateSerieDTO
    {
        return CreateSerieDTO::from($this->validated());
    }
}
