<?php

namespace App\Services\Sucursal;

use App\DTOs\Sucursal\CreateSucursalDTO;
use App\DTOs\Sucursal\UpdateSucursalDTO;
use App\Models\Sucursal;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class SucursalService
{
    public function crear(CreateSucursalDTO $dto): Sucursal
    {
        return DB::transaction(function () use ($dto): Sucursal {
            return Sucursal::create($dto->toArray());
        });
    }

    public function actualizar(Sucursal $sucursal, UpdateSucursalDTO $dto): Sucursal
    {
        return DB::transaction(function () use ($sucursal, $dto): Sucursal {
            $sucursal->update($dto->toArray());

            return $sucursal->fresh(['empresa']);
        });
    }

    public function eliminar(Sucursal $sucursal): void
    {
        $sucursal->delete();
    }

    /**
     * Verifica si un código de sucursal ya existe en la empresa (activa, inactiva o eliminada).
     *
     * @return array{
     *     id: int,
     *     empresa_id: int,
     *     codigo: string,
     *     nombre: string,
     *     direccion: string|null,
     *     telefono: string|null,
     *     email: string|null,
     *     es_principal: bool,
     *     is_active: bool,
     *     is_deleted: bool,
     *     estado: string
     * }|null
     */
    public function verificar(int $empresaId, string $codigo): ?array
    {
        $sucursal = Sucursal::withTrashed()
            ->where('empresa_id', $empresaId)
            ->where('codigo', $codigo)
            ->first();

        if (! $sucursal) {
            return null;
        }

        return [
            'id' => $sucursal->id,
            'empresa_id' => $sucursal->empresa_id,
            'codigo' => $sucursal->codigo,
            'nombre' => $sucursal->nombre,
            'direccion' => $sucursal->direccion,
            'telefono' => $sucursal->telefono,
            'email' => $sucursal->email,
            'es_principal' => $sucursal->es_principal,
            'is_active' => $sucursal->is_active,
            'is_deleted' => $sucursal->trashed(),
            'estado' => $sucursal->trashed() ? 'eliminada' : ($sucursal->is_active ? 'activa' : 'inactiva'),
        ];
    }

    /**
     * Restaura una sucursal eliminada o reactiva una inactiva.
     *
     * @param  array<string, mixed>|null  $datos
     */
    public function restaurar(int|Sucursal $sucursal, ?array $datos = null, ?User $user = null): Sucursal
    {
        $sucursalModel = is_int($sucursal)
            ? Sucursal::withTrashed()->findOrFail($sucursal)
            : $sucursal;

        return DB::transaction(function () use ($sucursalModel, $datos, $user): Sucursal {
            if ($sucursalModel->trashed()) {
                $sucursalModel->restore();
            }

            $sucursalModel->is_active = true;

            if ($datos) {
                $fillableData = array_intersect_key($datos, array_flip([
                    'nombre',
                    'direccion',
                    'telefono',
                    'email',
                    'ubigeo',
                    'departamento',
                    'provincia',
                    'distrito',
                    'urbanizacion',
                    'cod_local',
                    'es_principal',
                ]));
                $sucursalModel->fill(array_filter($fillableData, fn ($v) => $v !== null));
            }

            $sucursalModel->save();

            if ($user && ! $user->isSuperAdmin()) {
                $sucursalModel->users()->syncWithoutDetaching([$user->id]);
            }

            return $sucursalModel->fresh(['empresa']);
        });
    }

    public function toggleActivo(Sucursal $sucursal): Sucursal
    {
        $sucursal->update(['is_active' => ! $sucursal->is_active]);

        return $sucursal->fresh(['empresa']);
    }
}
