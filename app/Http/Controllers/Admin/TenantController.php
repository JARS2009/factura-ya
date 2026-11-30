<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\StoreTenantRequest;
use App\Http\Requests\Tenant\UpdateTenantRequest;
use App\Models\Tenant;
use App\Services\Tenant\TenantService;
use App\Services\User\UserService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TenantController extends Controller
{
    public function __construct(
        private readonly TenantService $tenantService,
    ) {}

    public function index(Request $request): Response
    {
        return Inertia::render('admin/tenants/Index', [
            'tenants' => $this->tenantService->listarPaginado($request),
            'filters' => $request->only(['search', 'tab']),
            'counts' => $this->tenantService->obtenerContadores(),
            'central_domain' => config('tenancy.central_domain'),
        ]);
    }

    public function store(StoreTenantRequest $request): RedirectResponse
    {
        $this->tenantService->crear($request->toDTO());

        return redirect()
            ->route('admin.tenants.index')
            ->with('success', 'Cliente creado exitosamente.');
    }

    public function toggle(Tenant $tenant): RedirectResponse
    {
        $this->tenantService->toggleActivo($tenant);

        return redirect()
            ->route('admin.tenants.index')
            ->with('success', 'Estado del cliente actualizado.');
    }

    public function edit(Tenant $tenant): Response
    {
        return Inertia::render('admin/tenants/Edit', [
            'tenant' => $tenant->load('domains'),
            ...$this->tenantService->obtenerDetalle($tenant),
        ]);
    }

    public function update(UpdateTenantRequest $request, Tenant $tenant): RedirectResponse
    {
        $this->tenantService->actualizar($tenant, $request->toDTO());

        return redirect()
            ->route('admin.tenants.index')
            ->with('success', 'Cliente actualizado exitosamente.');
    }

    public function destroy(Tenant $tenant): RedirectResponse
    {
        $this->tenantService->eliminar($tenant);

        return redirect()
            ->route('admin.tenants.index')
            ->with('success', 'Cliente eliminado exitosamente.');
    }

    /** Autocompleta por DNI el primer usuario del cliente. */
    public function consultarDni(string $dni, UserService $userService): JsonResponse
    {
        return response()->json($userService->consultarDni($dni));
    }
}
