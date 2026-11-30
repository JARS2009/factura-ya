<?php

namespace App\Http\Controllers\Empresa;

use App\Http\Controllers\Controller;
use App\Http\Requests\Empresa\StoreEmpresaRequest;
use App\Http\Requests\Empresa\UpdateConfiguracionEmpresaRequest;
use App\Http\Requests\Empresa\UpdateEmpresaLogoRequest;
use App\Http\Requests\Empresa\UpdateEmpresaRequest;
use App\Models\ConfiguracionEmpresa;
use App\Models\Empresa;
use App\Services\Context\ContextService;
use App\Services\Empresa\EmpresaService;
use App\Services\Facturacion\Pse\FacturaloException;
use App\Services\Facturacion\Pse\FacturaloRegistroService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class EmpresaController extends Controller
{
    public function __construct(
        private readonly EmpresaService $empresaService,
        private readonly ContextService $contextService,
        private readonly FacturaloRegistroService $facturalo,
    ) {}

    /** Se trabaja siempre sobre la empresa activa: no hay listado, se abre su ficha. */
    public function index(Request $request): RedirectResponse
    {
        // Conserva los mensajes de la acción que redirigió aquí.
        $request->session()->reflash();

        $empresa = Empresa::query()->find((int) $request->session()->get('empresa_activa_id'));

        return $empresa
            ? redirect()->route('empresas.show', $empresa)
            : redirect()->route('context.select');
    }

    public function show(Request $request, Empresa $empresa): Response
    {
        return $this->mostrar($request, $empresa, 'configuracion');
    }

    /** Misma ficha de la empresa, abierta en la pestaña de sucursales (URL propia: /empresas/{id}/sucursales). */
    public function sucursales(Request $request, Empresa $empresa): Response
    {
        return $this->mostrar($request, $empresa, 'sucursales');
    }

    private function mostrar(Request $request, Empresa $empresa, string $tab): Response
    {
        abort_unless($request->user()->puedeGestionarEmpresa($empresa), 403);

        $empresa->load(['configuracion']);

        $sucursales = $this->contextService->getSucursalesDisponibles($request->user(), $empresa->id);
        $sucursales->load('series');

        return Inertia::render('empresas/Show', [
            'empresa' => $empresa,
            'sucursales' => $sucursales,
            'tab' => $tab,
            'pse' => $this->facturalo->estadoPublico($empresa->configuracion),
        ]);
    }

    public function store(StoreEmpresaRequest $request): RedirectResponse
    {
        $existingEmpresa = Empresa::withTrashed()->where('ruc', $request->input('ruc'))->first();

        if ($existingEmpresa && ! $existingEmpresa->trashed() && $existingEmpresa->is_active) {
            return redirect()->back()
                ->withErrors(['ruc' => 'Esta empresa ya se encuentra registrada.'])
                ->withInput();
        }

        if ($existingEmpresa) {
            $empresa = $this->empresaService->restaurar($existingEmpresa, $request->validated(), $request->user());
            $mensaje = "Empresa '{$empresa->nombre}' restablecida correctamente.";
        } else {
            $empresa = $this->empresaService->crear($request->toDTO());
            $mensaje = "Empresa '{$empresa->nombre}' creada correctamente con su sucursal principal.";
        }

        return $this->volver($request)->with('success', $mensaje);
    }

    /**
     * Restaura una empresa eliminada o reactiva una inactiva.
     */
    public function restaurar(Request $request, ?int $empresaId = null): RedirectResponse|JsonResponse
    {
        abort_unless($request->user()->isSuperAdmin(), 403);

        $id = $empresaId ?? $request->input('id') ?? $request->input('empresa_id');
        $ruc = $request->input('ruc');

        $query = Empresa::withTrashed();
        if ($id) {
            $empresaModel = $query->findOrFail((int) $id);
        } elseif ($ruc) {
            $empresaModel = $query->where('ruc', $ruc)->firstOrFail();
        } else {
            abort(400, 'Identificador de empresa no especificado.');
        }

        $empresa = $this->empresaService->restaurar(
            $empresaModel,
            $request->only(['nombre', 'razon_social', 'direccion', 'telefono', 'email']),
            $request->user()
        );

        $mensaje = "Empresa '{$empresa->nombre}' restablecida correctamente.";

        if (! $request->header('X-Inertia') && ($request->wantsJson() || $request->ajax())) {
            return response()->json([
                'success' => true,
                'message' => $mensaje,
                'empresa' => $empresa,
            ]);
        }

        return $this->volver($request)->with('success', $mensaje);
    }

    public function update(UpdateEmpresaRequest $request, Empresa $empresa): RedirectResponse
    {
        $this->empresaService->actualizar($empresa, $request->toDTO());

        return $this->volver($request, $empresa)->with('success', 'Empresa actualizada correctamente.');
    }

    public function destroy(Request $request, Empresa $empresa): RedirectResponse
    {
        abort_unless($request->user()->isSuperAdmin(), 403);

        $this->empresaService->eliminar($empresa);

        return $this->volver($request)->with('success', 'Empresa eliminada correctamente.');
    }

    /** Actualiza la configuración SUNAT / facturación electrónica y los datos de la empresa. */
    public function updateConfiguracion(UpdateConfiguracionEmpresaRequest $request, Empresa $empresa): RedirectResponse
    {
        $validated = $request->validated();

        // Al pasar a producción por PSE se habilita primero en Facturalo: si falla, no se guarda nada.
        $configuracion = $empresa->configuracion;
        $pasaAProduccionPse = $request->metodoResultante() === ConfiguracionEmpresa::METODO_PSE
            && $validated['tipo_envio'] === 'produccion'
            && ! ($configuracion?->usaPse() && $configuracion->tipo_envio === 'produccion');

        if ($pasaAProduccionPse && $configuracion) {
            try {
                $this->facturalo->activarProduccion($configuracion);
            } catch (FacturaloException|ConnectionException $e) {
                $mensaje = $e instanceof FacturaloException ? $e->getMessage() : 'No se pudo conectar con Facturalo.';

                return back()->withErrors(['metodo_emision' => $mensaje])->with('error', $mensaje);
            }
        }

        $empresaData = array_filter([
            'nombre' => $validated['nombre'] ?? null,
            'razon_social' => $validated['razon_social'] ?? null,
            'ruc' => $validated['ruc'] ?? null,
            'direccion' => $validated['direccion'] ?? null,
            'telefono' => $validated['telefono'] ?? null,
            'email' => $validated['email'] ?? null,
            'moneda_principal' => $validated['moneda_principal'] ?? null,
            'is_active' => isset($validated['is_active']) ? (bool) $validated['is_active'] : null,
        ], static fn ($v) => $v !== null);

        if (! empty($empresaData)) {
            $empresa->update($empresaData);
        }

        $this->empresaService->actualizarConfiguracion(
            $empresa,
            $request->toDTO(),
            $request->file('certificado'),
        );

        return $this->volver($request, $empresa)
            ->with('success', 'Configuración de empresa guardada correctamente.');
    }

    /** Actualiza solo el logo de la empresa. */
    public function updateLogo(UpdateEmpresaLogoRequest $request, Empresa $empresa): RedirectResponse
    {
        abort_unless($request->user()->puedeGestionarEmpresa($empresa), 403);

        $this->empresaService->actualizarLogo($empresa, $request->file('logo'));

        return redirect()->back()
            ->with('success', 'Logo actualizado correctamente.');
    }

    /**
     * Consulta online a SUNAT (vía ApiPeru) los datos de una empresa por su RUC.
     */
    public function consultarRuc(string $ruc): JsonResponse
    {
        return response()->json($this->empresaService->consultarRuc($ruc));
    }

    /** Regresa a la pantalla desde la que se hizo el cambio. */
    private function volver(Request $request, ?Empresa $empresa = null): RedirectResponse
    {
        $referer = $request->headers->get('referer', '');

        if (
            $request->header('X-Context-Select')
            || str_contains($referer, 'context/select')
            || ! session()->has('empresa_activa_id')
        ) {
            return redirect()->route('context.select');
        }

        if ($empresa && str_contains($referer, 'empresas/'.$empresa->id)) {
            return redirect()->route('empresas.show', $empresa);
        }

        return redirect()->route('empresas.index');
    }
}
