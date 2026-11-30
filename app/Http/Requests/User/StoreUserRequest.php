<?php

namespace App\Http\Requests\User;

use App\DTOs\User\CreateUserDTO;
use Illuminate\Foundation\Http\FormRequest;

class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->isSuperAdmin();
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'role_id' => ['required', 'integer', 'exists:roles,id'],
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'num_doc' => ['nullable', 'string', 'max:20', 'unique:users,num_doc'],
            'password' => ['required', 'string', 'min:8'],
            'is_active' => ['boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'email.unique' => 'Este correo ya está registrado (puede estar en la pestaña Eliminados; restáuralo desde ahí).',
            'num_doc.unique' => 'Este documento ya está registrado (puede estar en la pestaña Eliminados; restáuralo desde ahí).',
        ];
    }

    public function toDTO(): CreateUserDTO
    {
        return CreateUserDTO::from($this->validated());
    }
}
