<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\DTOs\User\CreateUserDTO;
use App\DTOs\User\UpdateUserDTO;
use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Tenant\TenantService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class TenantUserController extends Controller
{
    public function __construct(
        private readonly TenantService $tenantService,
    ) {}

    public function store(Request $request, Tenant $tenant): RedirectResponse
    {
        $validated = $tenant->run(fn (): array => Validator::make($request->all(), [
            'role_id' => ['required', 'integer', 'exists:roles,id'],
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'num_doc' => ['nullable', 'string', 'max:20', 'unique:users,num_doc'],
            'password' => ['required', 'string', 'min:8'],
            'is_active' => ['boolean'],
        ], [
            'email.unique' => 'Este correo ya está registrado en este cliente.',
            'num_doc.unique' => 'Este documento ya está registrado en este cliente.',
        ])->validate());

        $this->tenantService->crearUsuario($tenant, CreateUserDTO::from($validated));

        return redirect()
            ->route('admin.tenants.edit', $tenant)
            ->with('success', 'Usuario creado exitosamente.');
    }

    public function update(Request $request, Tenant $tenant, int $user): RedirectResponse
    {
        $validated = $tenant->run(function () use ($request, $user): array {
            User::query()->findOrFail($user);

            return Validator::make($request->all(), [
                'role_id' => ['required', 'integer', 'exists:roles,id'],
                'name' => ['required', 'string', 'max:150'],
                'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user)],
                'num_doc' => ['nullable', 'string', 'max:20', Rule::unique('users', 'num_doc')->ignore($user)],
                'password' => ['nullable', 'string', 'min:8'],
                'is_active' => ['boolean'],
            ], [
                'email.unique' => 'Este correo ya está registrado en este cliente.',
                'num_doc.unique' => 'Este documento ya está registrado en este cliente.',
            ])->validate();
        });

        $this->tenantService->actualizarUsuario($tenant, $user, UpdateUserDTO::from($validated));

        return redirect()
            ->route('admin.tenants.edit', $tenant)
            ->with('success', 'Usuario actualizado exitosamente.');
    }

    public function toggle(Tenant $tenant, int $user): RedirectResponse
    {
        $this->tenantService->toggleUsuarioActivo($tenant, $user);

        return redirect()
            ->route('admin.tenants.edit', $tenant)
            ->with('success', 'Estado del usuario actualizado.');
    }

    public function destroy(Tenant $tenant, int $user): RedirectResponse
    {
        $this->tenantService->eliminarUsuario($tenant, $user);

        return redirect()
            ->route('admin.tenants.edit', $tenant)
            ->with('success', 'Usuario eliminado exitosamente.');
    }
}
