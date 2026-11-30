<?php

declare(strict_types=1);

namespace App\Http\Requests\Empresa;

use Illuminate\Foundation\Http\FormRequest;

class AltaPseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->puedeGestionarEmpresa($this->route('empresa'));
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'sol_usuario' => ['required', 'string', 'max:50'],
            'sol_clave' => ['required', 'string', 'max:100'],
            // SUNAT exige como mínimo el día siguiente (hora de Lima).
            'fecha_inicio' => ['nullable', 'date_format:Y-m-d', 'after:'.now('America/Lima')->toDateString()],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'sol_usuario' => 'usuario SOL',
            'sol_clave' => 'Clave SOL',
            'fecha_inicio' => 'fecha de inicio',
        ];
    }
}
