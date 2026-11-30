<?php

namespace App\Services\Context;

use App\Models\Empresa;
use App\Models\Sucursal;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

class ContextService
{
    /**
     * Obtiene las empresas disponibles para el usuario.
     *
     * @return Collection<int, Empresa>
     */
    public function getEmpresasDisponibles(User $user): Collection
    {
        $query = Empresa::query()
            ->with(['configuracion', 'sucursales'])
            ->where('is_active', true);

        if ($user->isSuperAdmin()) {
            return $query->orderBy('nombre')->get();
        }

        if ($user->isAdministrador()) {
            return $user->empresas()
                ->with(['configuracion', 'sucursales'])
                ->where('is_active', true)
                ->orderBy('nombre')
                ->get();
        }

        // Operador: obtener empresas de sus sucursales asignadas
        $empresaIds = $user->sucursales()
            ->where('is_active', true)
            ->pluck('empresa_id')
            ->unique()
            ->filter();

        return $query
            ->whereIn('id', $empresaIds)
            ->orderBy('nombre')
            ->get();
    }

    /**
     * Obtiene las sucursales disponibles para el usuario en una empresa.
     * - super-admin: todas las sucursales activas de la empresa.
     * - administrador: todas las de la empresa, solo si la tiene asignada.
     * - operador: solo las sucursales asignadas dentro de esa empresa.
     *
     * @return Collection<int, Sucursal>
     */
    public function getSucursalesDisponibles(User $user, int $empresaId): Collection
    {
        if ($user->puedeGestionarEmpresa($empresaId)) {
            return Sucursal::query()
                ->where('empresa_id', $empresaId)
                ->where('is_active', true)
                ->orderBy('nombre')
                ->get();
        }

        // Resto: solo las sucursales asignadas de esa empresa
        return $user->sucursales()
            ->where('empresa_id', $empresaId)
            ->where('is_active', true)
            ->orderBy('nombre')
            ->get();
    }

    /**
     * Valida y establece la empresa y sucursal activa en sesión.
     */
    public function setContexto(User $user, int $empresaId, int $sucursalId): Sucursal
    {
        // Validar acceso a empresa
        $empresas = $this->getEmpresasDisponibles($user);
        $empresa = $empresas->firstWhere('id', $empresaId);

        if (! $empresa) {
            abort(403, 'No tienes acceso a esta empresa.');
        }

        // Validar acceso a sucursal
        $sucursales = $this->getSucursalesDisponibles($user, $empresaId);
        $sucursal = $sucursales->firstWhere('id', $sucursalId);

        if (! $sucursal) {
            abort(403, 'No tienes acceso a esta sucursal.');
        }

        session([
            'empresa_activa_id' => $empresa->id,
            'empresa_activa_nombre' => $empresa->nombre,
            'sucursal_activa_id' => $sucursal->id,
            'sucursal_activa_nombre' => $sucursal->nombre,
        ]);

        return $sucursal;
    }

    /**
     * Intenta auto-seleccionar empresa y sucursal si el usuario solo tiene una opción en cada nivel.
     * Retorna true si se auto-seleccionó completamente, false si necesita elegir.
     */
    public function tryAutoSelect(User $user): bool
    {
        $empresas = $this->getEmpresasDisponibles($user);

        if ($empresas->count() !== 1) {
            return false;
        }

        $empresa = $empresas->first();
        $sucursales = $this->getSucursalesDisponibles($user, $empresa->id);

        if ($sucursales->count() !== 1) {
            return false;
        }

        $this->setContexto($user, $empresa->id, $sucursales->first()->id);

        return true;
    }

    /**
     * Limpia el contexto activo de la sesión.
     */
    public function limpiarContexto(): void
    {
        session()->forget([
            'empresa_activa_id',
            'empresa_activa_nombre',
            'sucursal_activa_id',
            'sucursal_activa_nombre',
        ]);
    }
}
