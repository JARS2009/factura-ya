<?php

namespace App\Http\Controllers\Sucursal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Sucursal\StoreSucursalRequest;
use App\Http\Requests\Sucursal\UpdateSucursalRequest;
use App\Models\Sucursal;
use App\Services\Sucursal\SucursalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class SucursalController extends Controller
{
    public function __construct(
        private readonly SucursalService $sucursalService,
    ) {}

    public function store(StoreSucursalRequest $request): RedirectResponse
    {
        $trashedSucursal = Sucursal::withTrashed()
            ->where('empresa_id', $request->input('empresa_id'))
            ->where('codigo', $request->input('codigo'))
            ->first();

        if ($trashedSucursal) {
            $sucursal = $this->sucursalService->restaurar($trashedSucursal, $request->validated(), $request->user());
            $mensaje = "Sucursal '{$sucursal->nombre}' restablecida y actualizada correctamente.";
        } else {
            $sucursal = $this->sucursalService->crear($request->toDTO());
            $mensaje = "Sucursal '{$sucursal->nombre}' creada correctamente.";
        }

        return $this->volver($request)->with('success', $mensaje);
    }

    /**
     * Verifica si un código de sucursal ya existe en la empresa (incluyendo eliminadas).
     */
    public function verificar(Request $request): JsonResponse
    {
        $empresaId = (int) $request->input('empresa_id');
        $codigo = (string) $request->input('codigo');

        if (! $empresaId || ! $codigo) {
            return response()->json(['existe' => false, 'sucursal' => null]);
        }

        abort_unless($request->user()->puedeGestionarEmpresa($empresaId), 403);

        $info = $this->sucursalService->verificar($empresaId, $codigo);

        return response()->json([
            'existe' => $info !== null,
            'sucursal' => $info,
        ]);
    }

    /**
     * Restaura una sucursal eliminada o reactiva una inactiva.
     */
    public function restaurar(Request $request, ?int $sucursalId = null): RedirectResponse|JsonResponse
    {
        $id = $sucursalId ?? $request->input('id') ?? $request->input('sucursal_id');
        $empresaId = $request->input('empresa_id');
        $codigo = $request->input('codigo');

        $query = Sucursal::withTrashed();
        if ($id) {
            $sucursalModel = $query->findOrFail((int) $id);
        } elseif ($empresaId && $codigo) {
            $sucursalModel = $query->where('empresa_id', $empresaId)->where('codigo', $codigo)->firstOrFail();
        } else {
            abort(400, 'Identificador de sucursal no especificado.');
        }

        abort_unless($request->user()->puedeGestionarEmpresa($sucursalModel->empresa_id), 403);

        $sucursal = $this->sucursalService->restaurar(
            $sucursalModel,
            $request->only(['nombre', 'direccion', 'telefono', 'email', 'ubigeo', 'departamento', 'provincia', 'distrito', 'urbanizacion', 'cod_local', 'es_principal']),
            $request->user()
        );

        $mensaje = "Sucursal '{$sucursal->nombre}' restablecida correctamente.";

        if (! $request->header('X-Inertia') && ($request->wantsJson() || $request->ajax())) {
            return response()->json([
                'success' => true,
                'message' => $mensaje,
                'sucursal' => $sucursal,
            ]);
        }

        return $this->volver($request)->with('success', $mensaje);
    }

    public function update(UpdateSucursalRequest $request, Sucursal $sucursal): RedirectResponse
    {
        $this->sucursalService->actualizar($sucursal, $request->toDTO());

        return $this->volver($request)
            ->with('success', "Sucursal '{$sucursal->nombre}' actualizada correctamente.");
    }

    public function destroy(Request $request, Sucursal $sucursal): RedirectResponse
    {
        abort_unless($request->user()->isSuperAdmin(), 403);

        $this->sucursalService->eliminar($sucursal);

        return $this->volver($request)->with('success', 'Sucursal eliminada correctamente.');
    }

    public function toggleActivo(Request $request, Sucursal $sucursal): RedirectResponse
    {
        abort_unless($request->user()->puedeGestionarEmpresa($sucursal->empresa_id), 403);

        $this->sucursalService->toggleActivo($sucursal);

        return $this->volver($request)->with('success', 'Estado de sucursal actualizado.');
    }

    /** Las sucursales se gestionan desde el selector de contexto o la ficha de su empresa. */
    private function volver(Request $request): RedirectResponse
    {
        if (
            $request->header('X-Context-Select')
            || str_contains($request->headers->get('referer', ''), 'context/select')
            || ! session()->has('empresa_activa_id')
        ) {
            return redirect()->route('context.select');
        }

        return redirect()->back(fallback: route('empresas.index'));
    }
}
