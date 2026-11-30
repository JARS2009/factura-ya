<?php

declare(strict_types=1);

namespace App\Services\Tenant;

use App\DTOs\Tenant\CreateTenantDTO;
use App\DTOs\Tenant\UpdateTenantDTO;
use App\DTOs\User\CreateUserDTO;
use App\DTOs\User\UpdateUserDTO;
use App\Models\Empresa;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class TenantService
{
    public function __construct(
        private readonly TenantPlanService $planService,
    ) {}

    /**
     * @return LengthAwarePaginator<int, Tenant>
     */
    public function listarPaginado(Request $request): LengthAwarePaginator
    {
        return Tenant::query()
            ->with('domains')
            ->when($request->search, fn ($q, $search) => $q->where(fn ($q) => $q
                ->whereLike('name', "%{$search}%")
                ->orWhereLike('email', "%{$search}%")
            ))
            ->when($request->tab === 'activos', fn ($q) => $q->where('is_active', true))
            ->when($request->tab === 'inactivos', fn ($q) => $q->where('is_active', false))
            ->latest()
            ->paginate(15)
            ->withQueryString();
    }

    /**
     * @return array{todos: int, activos: int, inactivos: int}
     */
    public function obtenerContadores(): array
    {
        return [
            'todos' => Tenant::count(),
            'activos' => Tenant::where('is_active', true)->count(),
            'inactivos' => Tenant::where('is_active', false)->count(),
        ];
    }

    /**
     * Usuarios, roles y empresas que viven en la base del tenant, para consultarlos desde el panel
     * central. Devuelve arreglos planos y solo con columnas seguras de mostrar.
     *
     * @return array{
     *     comprobantes_usados: int,
     *     usuarios: list<array{id: int, role_id: int|null, name: string, email: string, num_doc: string|null, rol: string|null, is_active: bool}>,
     *     roles: list<array{id: int, name: string, slug: string}>,
     *     empresas: list<array{id: int, nombre: string, razon_social: string|null, ruc: string, sucursales_count: int, is_active: bool}>
     * }
     */
    public function obtenerDetalle(Tenant $tenant): array
    {
        return $tenant->run(fn (): array => [
            'comprobantes_usados' => $this->planService->cupoComprobantes($tenant)['usados'],
            'usuarios' => User::query()
                ->with('role')
                ->orderBy('name')
                ->get()
                ->map(fn (User $user): array => [
                    'id' => $user->id,
                    'role_id' => $user->role_id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'num_doc' => $user->num_doc,
                    'rol' => $user->role?->name,
                    'is_active' => $user->is_active,
                ])
                ->values()
                ->all(),
            'roles' => Role::query()
                ->orderBy('id')
                ->get()
                ->map(fn (Role $role): array => [
                    'id' => $role->id,
                    'name' => $role->name,
                    'slug' => $role->slug,
                ])
                ->values()
                ->all(),
            'empresas' => Empresa::query()
                ->withCount('sucursales')
                ->orderBy('nombre')
                ->get()
                ->map(fn (Empresa $empresa): array => [
                    'id' => $empresa->id,
                    'nombre' => $empresa->nombre,
                    'razon_social' => $empresa->razon_social,
                    'ruc' => $empresa->ruc,
                    'sucursales_count' => (int) $empresa->getAttribute('sucursales_count'),
                    'is_active' => $empresa->is_active,
                ])
                ->values()
                ->all(),
        ]);
    }

    /**
     * Crea un tenant completo: registro central + BD física + migraciones
     * del tenant + dominio + primer usuario administrador dentro del tenant.
     */
    public function crear(CreateTenantDTO $dto): Tenant
    {
        /** @var Tenant $tenant */
        $tenant = Tenant::create([
            'id' => (string) Str::uuid(),
            'name' => $dto->name,
            'email' => $dto->email,
            'is_active' => $dto->is_active,
            'expires_at' => $dto->expires_at,
            'max_users' => $dto->max_users,
            'max_companies' => $dto->max_companies,
            'max_documents' => $dto->max_documents,
        ]);

        try {
            $subdomain = strtolower(trim($dto->subdomain));
            $tenant->domains()->create(['domain' => $subdomain]);

            $tenant->run(function () use ($dto): void {
                Artisan::call('db:seed', ['--class' => RoleSeeder::class, '--force' => true]);

                User::create([
                    'role_id' => Role::query()->where('slug', Role::SUPER_ADMIN)->value('id'),
                    'name' => $dto->admin_name,
                    'num_doc' => $dto->admin_num_doc,
                    'email' => strtolower($dto->admin_email),
                    'password' => $dto->admin_password,
                ]);
            });
        } catch (Throwable $e) {
            $tenant->delete();
            throw $e;
        }

        return $tenant->fresh(['domains']);
    }

    public function actualizar(Tenant $tenant, UpdateTenantDTO $dto): Tenant
    {
        $tenant->update($dto->toArray());

        return $tenant->fresh(['domains']);
    }

    public function toggleActivo(Tenant $tenant): Tenant
    {
        return DB::transaction(function () use ($tenant): Tenant {
            $tenant->update(['is_active' => ! $tenant->is_active]);

            return $tenant->fresh(['domains']);
        });
    }

    public function eliminar(Tenant $tenant): void
    {
        $tenant->delete();
    }

    public function crearUsuario(Tenant $tenant, CreateUserDTO $dto): User
    {
        $this->planService->exigirCupoDeUsuario($tenant);

        return $tenant->run(fn (): User => User::create([
            ...$dto->toArray(),
            'email' => strtolower($dto->email),
        ]));
    }

    public function actualizarUsuario(Tenant $tenant, int $userId, UpdateUserDTO $dto): User
    {
        return $tenant->run(function () use ($userId, $dto): User {
            $user = User::query()->findOrFail($userId);
            $data = $dto->toArray();
            $data['email'] = strtolower($dto->email);
            $user->update($data);

            return $user->fresh(['role']);
        });
    }

    public function toggleUsuarioActivo(Tenant $tenant, int $userId): User
    {
        return $tenant->run(function () use ($userId): User {
            $user = User::query()->findOrFail($userId);
            $user->update(['is_active' => ! $user->is_active]);

            return $user;
        });
    }

    public function eliminarUsuario(Tenant $tenant, int $userId): void
    {
        $tenant->run(function () use ($userId): void {
            User::query()->findOrFail($userId)->delete();
        });
    }
}
