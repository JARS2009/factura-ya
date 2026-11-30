<?php

namespace App\Http\Controllers\Cliente;

use App\Http\Controllers\Controller;
use App\Http\Requests\Cliente\SaveClienteRequest;
use App\Models\Cliente;
use App\Services\Cliente\ClienteService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ClienteController extends Controller
{
    public function __construct(
        private readonly ClienteService $service,
    ) {}

    public function index(Request $request): Response
    {
        return Inertia::render('configuracion/Clientes', [
            'clientes' => $this->service->listarPaginado($request->string('search')->trim()->value() ?: null),
            'filters' => $request->only('search'),
        ]);
    }

    public function store(SaveClienteRequest $request): RedirectResponse
    {
        $this->service->crear($request->toDTO());

        return back()->with('success', 'Cliente registrado correctamente.');
    }

    public function update(SaveClienteRequest $request, Cliente $cliente): RedirectResponse
    {
        $this->service->actualizar($cliente, $request->toDTO());

        return back()->with('success', 'Cliente actualizado correctamente.');
    }

    public function toggleActivo(Cliente $cliente): RedirectResponse
    {
        $this->service->alternarActivo($cliente);

        return back()->with('success', 'Estado actualizado.');
    }

    public function destroy(Cliente $cliente): RedirectResponse
    {
        $this->service->eliminar($cliente);

        return back()->with('success', 'Cliente eliminado correctamente.');
    }
}
