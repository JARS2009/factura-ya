<?php

namespace App\Http\Controllers\Producto;

use App\Http\Controllers\Controller;
use App\Http\Requests\Producto\SaveProductoRequest;
use App\Models\Producto;
use App\Services\Producto\ProductoService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ProductoController extends Controller
{
    public function __construct(
        private readonly ProductoService $service,
    ) {}

    public function index(Request $request): Response
    {
        return Inertia::render('configuracion/Productos', [
            'productos' => $this->service->listarPaginado($request->string('search')->trim()->value() ?: null),
            'filters' => $request->only('search'),
            'categorias' => Producto::query()->whereNotNull('categoria')->distinct()->orderBy('categoria')->pluck('categoria'),
            'detracciones' => collect((array) config('facturacion.detraccion.bienes'))
                ->map(fn (array $bien, string $codigo): array => ['value' => $codigo, 'label' => "{$codigo} - {$bien[0]}"])
                ->values(),
        ]);
    }

    public function store(SaveProductoRequest $request): RedirectResponse
    {
        $this->service->crear($request->toDTO());

        return back()->with('success', 'Producto registrado correctamente.');
    }

    public function update(SaveProductoRequest $request, Producto $producto): RedirectResponse
    {
        $this->service->actualizar($producto, $request->toDTO());

        return back()->with('success', 'Producto actualizado correctamente.');
    }

    public function toggleActivo(Producto $producto): RedirectResponse
    {
        $this->service->alternarActivo($producto);

        return back()->with('success', 'Estado actualizado.');
    }

    public function destroy(Producto $producto): RedirectResponse
    {
        $this->service->eliminar($producto);

        return back()->with('success', 'Producto eliminado correctamente.');
    }
}
