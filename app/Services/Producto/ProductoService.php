<?php

namespace App\Services\Producto;

use App\DTOs\Producto\ProductoDTO;
use App\Models\Producto;
use Illuminate\Pagination\LengthAwarePaginator;

class ProductoService
{
    /** @return LengthAwarePaginator<int, Producto> */
    public function listarPaginado(?string $search): LengthAwarePaginator
    {
        return Producto::query()
            ->when($search, fn ($query) => $query->where(fn ($query) => $query
                ->whereLike('nombre', "%{$search}%")
                ->orWhereLike('codigo', "%{$search}%")
                ->orWhereLike('categoria', "%{$search}%")))
            ->orderBy('nombre')
            ->paginate(15)
            ->withQueryString();
    }

    public function crear(ProductoDTO $dto): Producto
    {
        return Producto::create($dto->toArray());
    }

    public function actualizar(Producto $registro, ProductoDTO $dto): void
    {
        $registro->update($dto->toArray());
    }

    public function alternarActivo(Producto $registro): void
    {
        $registro->update(['is_active' => ! $registro->is_active]);
    }

    public function eliminar(Producto $registro): void
    {
        $registro->delete();
    }
}
