<?php

namespace App\Http\Controllers\Serie;

use App\Http\Controllers\Controller;
use App\Http\Requests\Serie\StoreSerieRequest;
use App\Http\Requests\Serie\UpdateSerieRequest;
use App\Models\Serie;
use App\Models\Sucursal;
use App\Services\Serie\SerieService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class SerieController extends Controller
{
    public function __construct(
        private readonly SerieService $serieService,
    ) {}

    public function listBySucursal(Request $request, Sucursal $sucursal): JsonResponse
    {
        $this->autorizar($request, $sucursal);

        return response()->json($this->serieService->listarPorSucursal($sucursal));
    }

    public function store(StoreSerieRequest $request, Sucursal $sucursal): RedirectResponse|JsonResponse
    {
        $serie = $this->serieService->crear($sucursal, $request->toDTO());

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Serie creada correctamente.',
                'serie' => $serie,
            ]);
        }

        return redirect()->back()->with('success', 'Serie creada correctamente.');
    }

    public function update(UpdateSerieRequest $request, Sucursal $sucursal, Serie $serie): RedirectResponse|JsonResponse
    {
        $actualizado = $this->serieService->actualizar($serie, $request->toDTO());

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Serie actualizada correctamente.',
                'serie' => $actualizado,
            ]);
        }

        return redirect()->back()->with('success', 'Serie actualizada correctamente.');
    }

    public function toggleEstado(Request $request, Sucursal $sucursal, Serie $serie): RedirectResponse|JsonResponse
    {
        $this->autorizar($request, $sucursal);

        $actualizado = $this->serieService->toggleEstado($serie);

        if (request()->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Estado de serie actualizado.',
                'serie' => $actualizado,
            ]);
        }

        return redirect()->back()->with('success', 'Estado de la serie actualizado.');
    }

    public function destroy(Request $request, Sucursal $sucursal, Serie $serie): RedirectResponse|JsonResponse
    {
        $this->autorizar($request, $sucursal);

        $this->serieService->eliminar($serie);

        if (request()->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Serie eliminada correctamente.',
            ]);
        }

        return redirect()->back()->with('success', 'Serie eliminada correctamente.');
    }

    private function autorizar(Request $request, Sucursal $sucursal): void
    {
        abort_unless($request->user()->puedeGestionarEmpresa($sucursal->empresa_id), 403);
    }
}
