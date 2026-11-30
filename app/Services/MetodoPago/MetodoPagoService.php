<?php

namespace App\Services\MetodoPago;

use App\DTOs\MetodoPago\MetodoPagoDTO;
use App\Models\MetodoPago;
use Illuminate\Pagination\LengthAwarePaginator;

class MetodoPagoService
{
    /** @return LengthAwarePaginator<int, MetodoPago> */
    public function listarPaginado(?string $search): LengthAwarePaginator
    {
        return MetodoPago::query()
            ->when($search, fn ($query) => $query->where(fn ($query) => $query
                ->whereLike('nombre', "%{$search}%")))
            ->orderBy('id')
            ->paginate(15)
            ->withQueryString();
    }

    public function crear(MetodoPagoDTO $dto): MetodoPago
    {
        return MetodoPago::create($dto->toArray());
    }

    public function actualizar(MetodoPago $registro, MetodoPagoDTO $dto): void
    {
        $registro->update($dto->toArray());
    }

    public function alternarActivo(MetodoPago $registro): void
    {
        $registro->update(['is_active' => ! $registro->is_active]);
    }

    public function eliminar(MetodoPago $registro): void
    {
        $registro->delete();
    }
}
