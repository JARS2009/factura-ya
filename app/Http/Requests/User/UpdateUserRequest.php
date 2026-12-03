<?php

namespace App\Http\Requests\User;

use App\DTOs\User\UpdateUserDTO;
use App\Services\WhatsApp\Telefono;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUserRequest extends FormRequest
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
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($this->route('user'))],
            'num_doc' => ['nullable', 'string', 'max:20', Rule::unique('users', 'num_doc')->ignore($this->route('user'))],
            'telefono' => ['nullable', 'string', 'max:20', 'regex:/^\d{10,15}$/', Rule::unique('users', 'telefono')->ignore($this->route('user'))],
            'password' => ['nullable', 'string', 'min:8'],
            'is_active' => ['boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'telefono.unique' => 'Este celular ya lo tiene otro usuario.',
            'telefono.regex' => 'Escribe un celular válido, por ejemplo 987654321.',
        ];
    }

    public function toDTO(): UpdateUserDTO
    {
        return UpdateUserDTO::from($this->validated());
    }
}
