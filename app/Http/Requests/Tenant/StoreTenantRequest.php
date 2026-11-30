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
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    public function toDTO(): CreateTenantDTO
    {
        $data = $this->validated();
        $data['subdomain'] = strtolower($data['subdomain']);

        return CreateTenantDTO::from($data);
    }
}
