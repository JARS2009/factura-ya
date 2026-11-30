<?php

namespace App\Http\Controllers\Context;

use App\Http\Controllers\Controller;
use App\Http\Requests\Context\SelectContextRequest;
use App\Services\Context\ContextService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ContextController extends Controller
{
    public function __construct(
        private readonly ContextService $contextService,
    ) {}

    /**
     * Muestra la pantalla de selección de empresa y sucursal.
     */
    public function select(Request $request): Response|RedirectResponse
    {
        $user = $request->user();
        $user->load('role');

        // Solo se salta la pantalla cuando hay una única empresa con una única sucursal y el
        // usuario no pidió verla: desde ahí también se crean empresas.
        if (! $request->boolean('elegir') && $this->contextService->tryAutoSelect($user)) {
            return redirect()->route('dashboard');
        }

        return Inertia::render('context/Select', [
            'empresas' => $this->contextService->getEmpresasDisponibles($user),
            'userRole' => $user->role?->slug,
            'permissions' => [
                'canCreate' => $user->isSuperAdmin(),
                'canCreateSucursal' => $user->isSuperAdmin() || $user->isAdministrador(),
                'canEdit' => $user->isSuperAdmin() || $user->isAdministrador(),
                'canDelete' => $user->isSuperAdmin(),
            ],
        ]);
    }

    /** Persiste la empresa y sucursal elegida en sesión. */
    public function store(SelectContextRequest $request): RedirectResponse
    {
        $user = $request->user();
        $user->load('role');

        $dto = $request->toDTO();

        $this->contextService->setContexto($user, $dto->empresa_id, $dto->sucursal_id);

        return redirect()->route('dashboard')
            ->with('success', 'Contexto seleccionado correctamente.');
    }

    /** Devuelve las sucursales de una empresa (JSON para carga dinámica). */
    public function getSucursales(Request $request, int $empresa): JsonResponse
    {
        $user = $request->user();
        $user->load('role');

        return response()->json($this->contextService->getSucursalesDisponibles($user, $empresa));
    }

    /** Limpia el contexto activo para cambiar de empresa/sucursal. */
    public function cambiar(): RedirectResponse
    {
        $this->contextService->limpiarContexto();

        return redirect()->route('context.select', ['elegir' => 1]);
    }
}
