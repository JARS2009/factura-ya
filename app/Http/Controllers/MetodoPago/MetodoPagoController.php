<?php

namespace App\Http\Controllers\MetodoPago;

use App\Http\Controllers\Controller;
use App\Http\Requests\MetodoPago\SaveMetodoPagoRequest;
use App\Models\MetodoPago;
use App\Services\MetodoPago\MetodoPagoService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MetodoPagoController extends Controller
{
    public function __construct(
        private readonly MetodoPagoService $service,
    ) {}

    public function index(Request $request): Response
    {
        return Inertia::render('configuracion/MetodosPago', [
            'metodos' => $this->service->listarPaginado($request->string('search')->trim()->value() ?: null),
            'filters' => $request->only('search'),
        ]);
    }

    public function store(SaveMetodoPagoRequest $request): RedirectResponse
    {
        $this->service->crear($request->toDTO());

        return back()->with('success', 'Método de pago registrado correctamente.');
    }

    public function update(SaveMetodoPagoRequest $request, MetodoPago $metodoPago): RedirectResponse
    {
        $this->service->actualizar($metodoPago, $request->toDTO());

        return back()->with('success', 'Método de pago actualizado correctamente.');
    }

    public function toggleActivo(MetodoPago $metodoPago): RedirectResponse
    {
        $this->service->alternarActivo($metodoPago);

        return back()->with('success', 'Estado actualizado.');
    }

    public function destroy(MetodoPago $metodoPago): RedirectResponse
    {
        $this->service->eliminar($metodoPago);

        return back()->with('success', 'Método de pago eliminado correctamente.');
    }
}
