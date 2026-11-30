<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Http\Middleware\EnsureBelongsToActiveSucursal;

/**
 * Contrato para modelos que pertenecen a una sucursal.
 *
 * Los modelos que implementan esta interfaz serán verificados
 * automáticamente por el middleware EnsureBelongsToActiveSucursal
 * para garantizar que las operaciones de mutación solo afecten
 * entidades de la sucursal activa del entorno de trabajo.
 *
 * @see EnsureBelongsToActiveSucursal
 */
interface BelongsToSucursal
{
    /**
     * Devuelve el ID de la sucursal a la que pertenece esta entidad.
     *
     * Para modelos con `sucursal_id` directo, devolver ese campo.
     * Para modelos con relación indirecta (ej: Mesa → Salon → sucursal_id),
     * navegar la relación para obtener el ID.
     */
    public function getOwnerSucursalId(): int;
}
