<?php

declare(strict_types=1);

namespace App\Http\Requests\MetodoPago;

use App\DTOs\MetodoPago\MetodoPagoDTO;
use App\Models\MetodoPago;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Sirve para crear y editar: al editar se ignora el propio registro en las reglas únicas. */
class SaveMetodoPagoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->isSuperAdmin() || $this->user()->isAdministrador();
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'nombre' => ['required', 'string', 'max:50', Rule::unique('metodos_pago', 'nombre')->whereNull('deleted_at')->ignore($this->route('metodoPago'))],
            'tipo' => ['required', Rule::in(MetodoPago::TIPOS)],
            'requiere_referencia' => ['boolean'],
            'requiere_comprobante_electronico' => ['boolean'],
            'is_active' => ['boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['nombre.unique' => 'Ya existe un método de pago con este nombre.'];
    }

    public function toDTO(): MetodoPagoDTO
    {
        return MetodoPagoDTO::from($this->validated());
    }
}
