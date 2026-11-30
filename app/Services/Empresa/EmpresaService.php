<?php

namespace App\Services\Empresa;

use App\DTOs\Empresa\CreateEmpresaDTO;
use App\DTOs\Empresa\UpdateConfiguracionEmpresaDTO;
use App\DTOs\Empresa\UpdateEmpresaDTO;
use App\Models\ConfiguracionEmpresa;
use App\Models\Empresa;
use App\Models\Sucursal;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Sunat\ApiPeruService;
use App\Services\Tenant\TenantPlanService;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class EmpresaService
{
    public function __construct(
        private readonly ApiPeruService $apiPeruService,
        private readonly TenantPlanService $planService,
    ) {}

    /**
     * Lista paginada de empresas con filtro por rol.
     *
     * @return LengthAwarePaginator<int, Empresa>
     */
    public function listarPaginado(Request $request, User $user): LengthAwarePaginator
    {
        $query = Empresa::query();

        // Super Admin ve todas; otros ven solo las asignadas
        if (! $user->isSuperAdmin()) {
            $query->whereHas('users', fn ($q) => $q->where('users.id', $user->id));
        }

        $query->when(
            $request->search,
            fn ($q, $search) => $q->where(function ($q) use ($search): void {
                $q->whereLike('nombre', "%{$search}%")
                    ->orWhereLike('ruc', "%{$search}%")
                    ->orWhereLike('razon_social', "%{$search}%");
            }),
        );

        return $query->with(['configuracion', 'sucursales'])->latest()->paginate(15);
    }

    public function crear(CreateEmpresaDTO $dto): Empresa
    {
        $this->exigirCupo();

        return DB::transaction(function () use ($dto): Empresa {
            $empresa = Empresa::create($dto->toArray());

            // Crear configuración por defecto
            ConfiguracionEmpresa::create([
                'empresa_id' => $empresa->id,
            ]);

            // Crear automáticamente la Sucursal Principal por defecto
            $maxCodigo = Sucursal::withTrashed()->max('codigo');
            $nextNum = $maxCodigo ? ((int) $maxCodigo) + 1 : 1;

            Sucursal::create([
                'empresa_id' => $empresa->id,
                'codigo' => str_pad((string) $nextNum, 4, '0', STR_PAD_LEFT),
                'nombre' => 'Sucursal Principal',
                'direccion' => $empresa->direccion,
                'telefono' => $empresa->telefono,
                'email' => $empresa->email,
                'es_principal' => true,
                'is_active' => true,
            ]);

            return $empresa->load(['configuracion', 'sucursales']);
        });
    }

    public function actualizar(Empresa $empresa, UpdateEmpresaDTO $dto): Empresa
    {
        return DB::transaction(function () use ($empresa, $dto): Empresa {
            $empresa->update($dto->toArray());

            return $empresa->fresh(['configuracion']);
        });
    }

    public function actualizarConfiguracion(
        Empresa $empresa,
        UpdateConfiguracionEmpresaDTO $dto,
        ?UploadedFile $certificado = null,
    ): ConfiguracionEmpresa {
        return DB::transaction(function () use ($empresa, $dto, $certificado): ConfiguracionEmpresa {
            $configuracion = $empresa->configuracion()->firstOrCreate([
                'empresa_id' => $empresa->id,
            ]);

            $data = $dto->toArray();

            if ($certificado) {
                if ($configuracion->certificado_path && Storage::disk('local')->exists($configuracion->certificado_path)) {
                    Storage::disk('local')->delete($configuracion->certificado_path);
                }
                $path = $certificado->store("empresas/{$empresa->id}/certificados", 'local');
                $data['certificado_path'] = $path;
            }

            if (empty($dto->sol_clave)) {
                unset($data['sol_clave']);
            }

            if (empty($dto->client_secret)) {
                unset($data['client_secret']);
            }

            if (empty($dto->client_secret_gre)) {
                unset($data['client_secret_gre']);
            }

            if (empty($dto->certificado_password)) {
                unset($data['certificado_password']);
            }

            $configuracion->update($data);

            return $configuracion->fresh();
        });
    }

    public function actualizarLogo(Empresa $empresa, UploadedFile $logo): Empresa
    {
        return DB::transaction(function () use ($empresa, $logo): Empresa {
            if ($empresa->logo && Storage::disk('public')->exists($empresa->logo)) {
                Storage::disk('public')->delete($empresa->logo);
            }

            $path = $logo->store('empresas/logos', 'public');
            $empresa->update(['logo' => $path]);

            return $empresa->fresh();
        });
    }

    public function eliminar(Empresa $empresa): void
    {
        $empresa->delete();
    }

    /**
     * Restaura una empresa eliminada (soft-deleted) o reactiva una inactiva,
     * reactivando también su sucursal principal y asegurando acceso al usuario.
     *
     * @param  array<string, mixed>|null  $datos
     */
    public function restaurar(int|Empresa $empresa, ?array $datos = null, ?User $user = null): Empresa
    {
        $empresaModel = is_int($empresa)
            ? Empresa::withTrashed()->findOrFail($empresa)
            : $empresa;

        // Reactivar una empresa que no está eliminada no ocupa un cupo nuevo.
        if ($empresaModel->trashed()) {
            $this->exigirCupo();
        }

        return DB::transaction(function () use ($empresaModel, $datos, $user): Empresa {
            if ($empresaModel->trashed()) {
                $empresaModel->restore();
            }

            $empresaModel->is_active = true;

            if ($datos) {
                $fillableData = array_intersect_key($datos, array_flip([
                    'nombre',
                    'razon_social',
                    'direccion',
                    'telefono',
                    'email',
                    'moneda_principal',
                ]));
                $empresaModel->fill(array_filter($fillableData, fn ($v) => $v !== null));
            }

            $empresaModel->save();

            // Asegurar configuración
            ConfiguracionEmpresa::firstOrCreate([
                'empresa_id' => $empresaModel->id,
            ]);

            // Restaurar o crear sucursal principal
            $sucursalPrincipal = Sucursal::withTrashed()
                ->where('empresa_id', $empresaModel->id)
                ->where('es_principal', true)
                ->first();

            if ($sucursalPrincipal) {
                if ($sucursalPrincipal->trashed()) {
                    $sucursalPrincipal->restore();
                }
                $sucursalPrincipal->update(['is_active' => true]);
            } else {
                $todasSucursales = Sucursal::withTrashed()->where('empresa_id', $empresaModel->id)->get();
                if ($todasSucursales->isNotEmpty()) {
                    $primera = $todasSucursales->first();
                    if ($primera->trashed()) {
                        $primera->restore();
                    }
                    $primera->update(['is_active' => true, 'es_principal' => true]);
                    $sucursalPrincipal = $primera;
                } else {
                    $maxCodigo = Sucursal::withTrashed()->max('codigo');
                    $nextNum = $maxCodigo ? ((int) $maxCodigo) + 1 : 1;

                    $sucursalPrincipal = Sucursal::create([
                        'empresa_id' => $empresaModel->id,
                        'codigo' => str_pad((string) $nextNum, 4, '0', STR_PAD_LEFT),
                        'nombre' => 'Sucursal Principal',
                        'direccion' => $empresaModel->direccion,
                        'telefono' => $empresaModel->telefono,
                        'email' => $empresaModel->email,
                        'es_principal' => true,
                        'is_active' => true,
                    ]);
                }
            }

            // Asignar al usuario actual si no es super-admin
            if ($user && ! $user->isSuperAdmin()) {
                $empresaModel->users()->syncWithoutDetaching([$user->id]);
                $sucursalPrincipal->users()->syncWithoutDetaching([$user->id]);
            }

            return $empresaModel->fresh(['configuracion', 'sucursales']);
        });
    }

    private function exigirCupo(): void
    {
        $tenant = tenant();

        if ($tenant instanceof Tenant) {
            $this->planService->exigirCupoDeEmpresa($tenant);
        }
    }

    /**
     * Consulta la API ApiPeru para obtener razón social y dirección fiscal por RUC,
     * e incluye el estado de la empresa si ya existe localmente (activa, inactiva o eliminada).
     *
     * @return array{
     *     success: bool,
     *     razon_social: string|null,
     *     direccion: string|null,
     *     departamento: string|null,
     *     provincia: string|null,
     *     distrito: string|null,
     *     ubigeo: string|null,
     *     estado: string|null,
     *     condicion: string|null,
     *     error: string|null,
     *     empresa_local: array{
     *         id: int,
     *         nombre: string,
     *         razon_social: string|null,
     *         ruc: string,
     *         is_active: bool,
     *         is_deleted: bool,
     *         estado: string
     *     }|null
     * }
     */
    public function consultarRuc(string $ruc): array
    {
        $localEmpresa = Empresa::withTrashed()->where('ruc', $ruc)->first();
        $empresaLocal = null;

        if ($localEmpresa) {
            $empresaLocal = [
                'id' => $localEmpresa->id,
                'nombre' => $localEmpresa->nombre,
                'razon_social' => $localEmpresa->razon_social,
                'ruc' => $localEmpresa->ruc,
                'is_active' => $localEmpresa->is_active,
                'is_deleted' => $localEmpresa->trashed(),
                'estado' => $localEmpresa->trashed() ? 'eliminada' : ($localEmpresa->is_active ? 'activa' : 'inactiva'),
            ];
        }

        $resultado = $this->apiPeruService->consultarRuc($ruc);

        if (! $resultado['success']) {
            return [
                'success' => $empresaLocal !== null,
                'razon_social' => $empresaLocal['razon_social'] ?? null,
                'direccion' => null,
                'departamento' => null,
                'provincia' => null,
                'distrito' => null,
                'ubigeo' => null,
                'estado' => null,
                'condicion' => null,
                'error' => $empresaLocal ? null : ($resultado['error'] ?? 'No se encontraron datos para el RUC especificado.'),
                'empresa_local' => $empresaLocal,
            ];
        }

        $data = $resultado['data'] ?? [];

        return [
            'success' => true,
            'razon_social' => $data['nombre_o_razon_social'] ?? null,
            'direccion' => $data['direccion_completa'] ?? $data['direccion'] ?? null,
            'departamento' => $data['departamento'] ?? null,
            'provincia' => $data['provincia'] ?? null,
            'distrito' => $data['distrito'] ?? null,
            'ubigeo' => $data['ubigeo_sunat'] ?? null,
            'estado' => $data['estado'] ?? null,
            'condicion' => $data['condicion'] ?? null,
            'error' => null,
            'empresa_local' => $empresaLocal,
        ];
    }
}
