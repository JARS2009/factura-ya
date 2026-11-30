<?php

namespace App\Services\Serie;

use App\DTOs\Serie\CreateSerieDTO;
use App\DTOs\Serie\UpdateSerieDTO;
use App\Models\Serie;
use App\Models\Sucursal;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class SerieService
{
    /** @return Collection<int, Serie> */
    public function listarPorSucursal(Sucursal $sucursal): Collection
    {
        return $sucursal->series()
            ->orderBy('tipo_documento')
            ->orderBy('codigo_serie')
            ->get();
    }

    public function crear(Sucursal $sucursal, CreateSerieDTO $dto): Serie
    {
        return DB::transaction(function () use ($sucursal, $dto): Serie {
            return $sucursal->series()->create($dto->toArray());
        });
    }

    public function actualizar(Serie $serie, UpdateSerieDTO $dto): Serie
    {
        return DB::transaction(function () use ($serie, $dto): Serie {
            $serie->update($dto->toArray());

            return $serie->fresh();
        });
    }

    public function toggleEstado(Serie $serie): Serie
    {
        return DB::transaction(function () use ($serie): Serie {
            $serie->update([
                'estado' => $serie->estado === 'activo' ? 'inactivo' : 'activo',
            ]);

            return $serie->fresh();
        });
    }

    public function eliminar(Serie $serie): void
    {
        $serie->delete();
    }
}
