<?php

namespace App\Http\Requests\User;

use App\DTOs\User\CreateUserDTO;
use App\Services\WhatsApp\Telefono;
use Illuminate\Foundation\Http\FormRequest;

class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->isSuperAdmin();
    }

    /** Se guarda solo con dígitos y código de país, para compararlo con el que escribe por WhatsApp. */
    protected function prepareForValidation(): void
    {
        if ($this->filled('telefono')) {
            $this->merge(['telefono' => Telefono::normalizar($this->string('telefono')->toString()) ?? $this->string('telefono')->toString()]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'role_id' => ['required', 'integer', 'exists:roles,id'],
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'num_doc' => ['nullable', 'string', 'max:20', 'unique:users,num_doc'],
            'telefono' => ['nullable', 'string', 'max:20', 'regex:/^\d{10,15}$/', 'unique:users,telefono'],
            'password' => ['required', 'string', 'min:8'],
            'is_active' => ['boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'email.unique' => 'Este correo ya está registrado (puede estar en la pestaña Eliminados; restáuralo desde ahí).',
            'num_doc.unique' => 'Este documento ya está registrado (puede estar en la pestaña Eliminados; restáuralo desde ahí).',
            'telefono.unique' => 'Este celular ya lo tiene otro usuario.',
            'telefono.regex' => 'Escribe un celular válido, por ejemplo 987654321.',
        ];
    }

    public function toDTO(): CreateUserDTO
    {
        return CreateUserDTO::from($this->validated());
    }
}
