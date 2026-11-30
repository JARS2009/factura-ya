<?php

declare(strict_types=1);

namespace App\Http\Requests\Serie;

use App\DTOs\Serie\UpdateSerieDTO;
use App\Models\Serie;
use App\Models\Sucursal;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSerieRequest extends FormRequest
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
        /** @var Serie|null $serie */
        $serie = $this->route('serie');

        return [
            'tipo_documento' => ['required', 'string', Rule::in(Serie::TIPOS_COMPROBANTE)],
            'codigo_serie' => [
                'required',
                'string',
                'max:10',
                Rule::unique('series')->where(fn ($q) => $q->where('sucursal_id', $sucursal?->id)
                    ->where('tipo_documento', $this->input('tipo_documento'))
                )->ignore($serie?->id),
            ],
            'numero_actual' => ['required', 'integer', 'min:1'],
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

    public function toDTO(): UpdateSerieDTO
    {
        return UpdateSerieDTO::from($this->validated());
    }
}
