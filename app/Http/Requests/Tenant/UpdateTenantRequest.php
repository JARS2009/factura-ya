<?php

declare(strict_types=1);

namespace App\Http\Requests\Tenant;

use App\DTOs\Tenant\UpdateTenantDTO;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateTenantRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:255'],
            'expires_at' => ['required', 'date_format:Y-m-d'],
            'max_users' => ['required', 'integer', 'min:1', 'max:10000'],
            'max_companies' => ['required', 'integer', 'min:1', 'max:10000'],
            'document_plan' => ['required', Rule::in(['unlimited', 'limited'])],
            'max_documents' => ['exclude_if:document_plan,unlimited', 'required', 'integer', 'min:1', 'max:10000000'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'expires_at' => 'fecha de vencimiento',
            'max_users' => 'límite de usuarios',
            'max_companies' => 'límite de empresas',
            'document_plan' => 'plan de comprobantes',
            'max_documents' => 'cantidad de comprobantes',
        ];
    }

    public function toDTO(): UpdateTenantDTO
    {
        return UpdateTenantDTO::from($this->validated());
    }
}
