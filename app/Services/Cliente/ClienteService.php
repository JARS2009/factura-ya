<?php

namespace App\Services\Cliente;

use App\DTOs\Cliente\ClienteDTO;
use App\Models\Cliente;
use Illuminate\Pagination\LengthAwarePaginator;

class ClienteService
{
    /** @return LengthAwarePaginator<int, Cliente> */
    public function listarPaginado(?string $search): LengthAwarePaginator
    {
        return Cliente::query()
            ->when($search, fn ($query) => $query->where(fn ($query) => $query
                ->whereLike('nombre', "%{$search}%")
                ->orWhereLike('numero_documento', "%{$search}%")
                ->orWhereLike('email', "%{$search}%")
                ->orWhereLike('telefono', "%{$search}%")))
            ->orderBy('nombre')
            ->paginate(15)
            ->withQueryString();
    }

    public function crear(ClienteDTO $dto): Cliente
    {
        return Cliente::create($dto->toArray());
    }

    public function actualizar(Cliente $registro, ClienteDTO $dto): void
    {
        $registro->update($dto->toArray());
    }

    public function alternarActivo(Cliente $registro): void
    {
        $registro->update(['is_active' => ! $registro->is_active]);
    }

    public function eliminar(Cliente $registro): void
    {
        $registro->delete();
    }
}
