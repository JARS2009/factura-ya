<?php

declare(strict_types=1);

namespace App\Services\Tenant;

use App\Models\Empresa;
use App\Models\Serie;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cupos contratados por cada cliente. Cuentan los registros no eliminados, activos o no.
 *
 * Los errores usan la clave `limite`, que el frontend muestra como notificación.
 */
class TenantPlanService
{
    /** Las notas de venta son internas: no descuentan de la bolsa. */
    public const TIPOS_CON_CUOTA = [Serie::TIPO_BOLETA, Serie::TIPO_FACTURA];

    /**
     * @return array{usados: int, maximo: int|null}
     */
    public function cupoUsuarios(Tenant $tenant): array
    {
        return [
            'usados' => $tenant->run(fn (): int => User::query()->count()),
            'maximo' => $tenant->max_users,
        ];
    }

    /**
     * @return array{usados: int, maximo: int|null}
     */
    public function cupoEmpresas(Tenant $tenant): array
    {
        return [
            'usados' => $tenant->run(fn (): int => Empresa::query()->count()),
            'maximo' => $tenant->max_companies,
        ];
    }

    /**
     * @return array{usados: int, maximo: int|null}
     */
    public function cupoComprobantes(Tenant $tenant): array
    {
        return [
            'usados' => $tenant->run(fn (): int => (int) DB::table('document_usage')->value('used')),
            'maximo' => $tenant->max_documents,
        ];
    }

    /**
     * Descuenta un comprobante. La comprobación y el descuento son una sola sentencia, así dos
     * emisiones simultáneas no pueden pasarse de la bolsa.
     *
     * @throws ValidationException
     */
    public function consumirComprobante(Tenant $tenant): void
    {
        $maximo = $tenant->max_documents;

        $descontados = $tenant->run(fn (): int => DB::table('document_usage')
            ->when($maximo !== null, fn (Builder $query) => $query->where('used', '<', $maximo))
            ->increment('used'));

        if ($descontados === 0) {
            throw ValidationException::withMessages([
                'limite' => "Se agotaron los {$maximo} comprobantes contratados. Recarga para seguir emitiendo.",
            ]);
        }
    }

    /** Devuelve a la bolsa un comprobante que SUNAT o el PSE rechazaron. */
    public function devolverComprobante(Tenant $tenant): void
    {
        $tenant->run(fn (): int => DB::table('document_usage')->where('used', '>', 0)->decrement('used'));
    }

    /** @throws ValidationException */
    public function exigirCupoDeUsuario(Tenant $tenant): void
    {
        $this->exigirCupo($this->cupoUsuarios($tenant), 'usuario(s)');
    }

    /** @throws ValidationException */
    public function exigirCupoDeEmpresa(Tenant $tenant): void
    {
        $this->exigirCupo($this->cupoEmpresas($tenant), 'empresa(s)');
    }

    /**
     * @param  array{usados: int, maximo: int|null}  $cupo
     *
     * @throws ValidationException
     */
    private function exigirCupo(array $cupo, string $recurso): void
    {
        if ($cupo['maximo'] === null || $cupo['usados'] < $cupo['maximo']) {
            return;
        }

        throw ValidationException::withMessages([
            'limite' => "Se alcanzó el límite del plan: {$cupo['maximo']} {$recurso}. Amplía el plan para agregar más.",
        ]);
    }
}
