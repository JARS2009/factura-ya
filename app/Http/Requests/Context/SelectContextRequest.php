<?php

declare(strict_types=1);

namespace App\Http\Requests\Context;

use App\DTOs\Context\SelectContextDTO;
use Illuminate\Foundation\Http\FormRequest;

class SelectContextRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'empresa_id' => ['required', 'integer', 'exists:empresas,id'],
            'sucursal_id' => ['required', 'integer', 'exists:sucursales,id'],
        ];
    }

    public function toDTO(): SelectContextDTO
    {
        return SelectContextDTO::from($this->validated());
    }
}
