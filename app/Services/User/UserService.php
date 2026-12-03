<?php

namespace App\Services\User;

use App\DTOs\User\CreateUserDTO;
use App\DTOs\User\UpdateUserDTO;
use App\Models\Empresa;
use App\Models\Role;
use App\Models\Sucursal;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Sunat\ApiPeruService;
use App\Services\Tenant\TenantPlanService;
use App\Services\WhatsApp\VinculoWhatsAppService;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class UserService
{
    public function __construct(
        private readonly ApiPeruService $apiPeruService,
        private readonly TenantPlanService $planService,
        private readonly VinculoWhatsAppService $whatsapp,
    ) {}

    /** @return LengthAwarePaginator<int, User> */
    public function listarPaginado(Request $request): LengthAwarePaginator
    {
        return User::query()
            ->with(['role', 'empresas', 'sucursales'])
            ->when(
                $request->search,
                fn ($q, $search) => $q->where(fn ($q) => $q
                    ->whereLike('name', "%{$search}%")
                    ->orWhereLike('email', "%{$search}%")
                    ->orWhereLike('num_doc', "%{$search}%")),
            )
            ->when($request->estado === 'eliminados', fn ($q) => $q->onlyTrashed())
            ->when(
                in_array($request->estado, ['activos', 'inactivos'], true),
                fn ($q) => $q->where('is_active', $request->estado === 'activos'),
            )
            ->latest()
            ->paginate(15)
            ->withQueryString();
    }

    /** @return array{todos: int, activos: int, inactivos: int, eliminados: int} */
    public function contarPorEstado(): array
    {
        $activos = User::query()->where('is_active', true)->count();
        $inactivos = User::query()->where('is_active', false)->count();

        return [
            'todos' => $activos + $inactivos,
            'activos' => $activos,
            'inactivos' => $inactivos,
            'eliminados' => User::onlyTrashed()->count(),
        ];
    }

    public function restaurar(User $user): User
    {
        $this->exigirCupo();

        $user->restore();

        return $user;
    }

    public function alternarActivo(User $user): User
    {
        $user->update(['is_active' => ! $user->is_active]);

        return $user;
    }

    public function crear(CreateUserDTO $dto): User
    {
        $this->exigirCupo();

        return DB::transaction(function () use ($dto): User {
            return User::create($dto->toArray());
        });
    }

    public function actualizar(User $user, UpdateUserDTO $dto): User
    {
        $telefonoAnterior = $user->telefono;

        $user = DB::transaction(function () use ($user, $dto): User {
            $user->update($dto->toArray());

            return $user->fresh(['role']);
        });

        // Otro número: el anterior deja de poder emitir y hay que volver a conectar.
        if ($telefonoAnterior !== $user->telefono) {
            $this->whatsapp->desconectar($user);
        }

        return $user;
    }

    private function exigirCupo(): void
    {
        $tenant = tenant();

        if ($tenant instanceof Tenant) {
            $this->planService->exigirCupoDeUsuario($tenant);
        }
    }

    public function eliminar(User $user): void
    {
        $this->whatsapp->desconectar($user);
        $user->delete();
    }

    /**
     * Asigna empresas al usuario (sync completo).
     *
     * @param  array<int>  $empresaIds
     */
    public function asignarEmpresas(User $user, array $empresaIds): void
    {
        $user->empresas()->sync($empresaIds);
    }

    /**
     * Asigna sucursales al usuario (sync completo).
     *
     * @param  array<int>  $sucursalIds
     */
    public function asignarSucursales(User $user, array $sucursalIds): void
    {
        $user->sucursales()->sync($sucursalIds);
    }

    /** @return Collection<int, Role> */
    public function getRoles(): Collection
    {
        return Role::query()->orderBy('name')->get();
    }

    /** @return Collection<int, Empresa> */
    public function getEmpresas(): Collection
    {
        return Empresa::query()
            ->where('is_active', true)
            ->orderBy('nombre')
            ->get();
    }

    /**
     * Sucursales activas de una empresa.
     *
     * @return Collection<int, Sucursal>
     */
    public function getSucursalesByEmpresa(int $empresaId): Collection
    {
        return Sucursal::query()
            ->where('empresa_id', $empresaId)
            ->where('is_active', true)
            ->orderBy('nombre')
            ->get();
    }

    /**
     * Consulta la API ApiPeru para obtener datos por DNI en RENIEC.
     *
     * @return array{
     *     success: bool,
     *     nombre_completo: string|null,
     *     nombres: string|null,
     *     apellido_paterno: string|null,
     *     apellido_materno: string|null,
     *     error: string|null
     * }
     */
    public function consultarDni(string $dni): array
    {
        $resultado = $this->apiPeruService->consultarDni($dni);

        if (! $resultado['success']) {
            return [
                'success' => false,
                'nombre_completo' => null,
                'nombres' => null,
                'apellido_paterno' => null,
                'apellido_materno' => null,
                'error' => $resultado['error'] ?? 'No se encontraron datos para el DNI especificado.',
            ];
        }

        $data = $resultado['data'] ?? [];

        $nombreCompleto = $data['nombre_completo'] ?? null;
        if (! $nombreCompleto || trim($nombreCompleto) === '') {
            $nombreCompleto = trim(implode(' ', array_filter([
                $data['nombres'] ?? null,
                $data['apellido_paterno'] ?? null,
                $data['apellido_materno'] ?? null,
            ])));
        }

        return [
            'success' => true,
            'nombre_completo' => $nombreCompleto !== '' ? $nombreCompleto : null,
            'nombres' => $data['nombres'] ?? null,
            'apellido_paterno' => $data['apellido_paterno'] ?? null,
            'apellido_materno' => $data['apellido_materno'] ?? null,
            'error' => null,
        ];
    }
}
