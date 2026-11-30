<?php

declare(strict_types=1);

namespace App\Http\Requests\Tenant;

use App\DTOs\Tenant\CreateTenantDTO;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTenantRequest extends FormRequest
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
            'subdomain' => [
                'required',
                'string',
                'lowercase',
                'alpha_dash',
                'max:63',
                Rule::notIn(['admin', 'www', 'api']),
                Rule::unique('domains', 'domain'),
            ],
            'admin_num_doc' => ['required', 'digits:8'],
            'admin_name' => ['required', 'string', 'max:150'],
            'admin_email' => ['required', 'email', 'max:255'],
            'admin_password' => ['required', 'string', 'min:8', 'confirmed'],
            'expires_at' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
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

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'expires_at.after_or_equal' => 'La fecha de vencimiento no puede ser anterior a hoy.',
        ];
    }

    public function toDTO(): CreateTenantDTO
    {
        $data = $this->validated();
        $data['subdomain'] = strtolower($data['subdomain']);

        return CreateTenantDTO::from($data);
    }
}
