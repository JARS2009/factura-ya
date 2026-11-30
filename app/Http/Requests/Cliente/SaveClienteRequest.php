<?php

declare(strict_types=1);

namespace App\Http\Requests\Cliente;

use App\DTOs\Cliente\ClienteDTO;
use App\Models\Cliente;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Sirve para crear y editar: al editar se ignora el propio registro en las reglas únicas. */
class SaveClienteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->isSuperAdmin() || $this->user()->isAdministrador();
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'tipo_documento' => ['required', Rule::in(Cliente::TIPOS_DOCUMENTO)],
            'numero_documento' => [
                Rule::requiredIf($this->input('tipo_documento') !== Cliente::DOC_SIN_DOCUMENTO),
                'nullable',
                'string',
                ...match ($this->input('tipo_documento')) {
                    Cliente::DOC_DNI => ['digits:8'],
                    Cliente::DOC_RUC => ['digits:11'],
                    default => ['max:20'],
                },
                Rule::unique('clientes', 'numero_documento')
                    ->where('tipo_documento', $this->input('tipo_documento'))
                    ->whereNull('deleted_at')
                    ->ignore($this->route('cliente')),
            ],
            'nombre' => ['required', 'string', 'max:200'],
            'direccion' => ['nullable', 'string', 'max:500'],
            'telefono' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:100'],
            'is_active' => ['boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['numero_documento.unique' => 'Ya existe un cliente con este documento.'];
    }

    public function toDTO(): ClienteDTO
    {
        return ClienteDTO::from($this->validated());
    }
}
