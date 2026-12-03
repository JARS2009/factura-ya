<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\IaApiKey;
use App\Services\IA\ClienteIa;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Panel central: claves de IA que usan todos los clientes (con rotación por prioridad).
 * Lo protege el dominio admin y el middleware `auth` de sus rutas.
 */
class IaApiKeyController extends Controller
{
    public function index(): Response
    {

        return Inertia::render('admin/ia/Index', [
            'claves' => IaApiKey::orderBy('prioridad')->orderBy('id')->get()->map(fn (IaApiKey $k) => $this->formato($k)),
            'modelos' => ClienteIa::modelosSugeridos(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $datos = $this->validar($request, true);

        $clave = IaApiKey::create([
            ...$datos,
            'prioridad' => $datos['prioridad'] ?? ((int) IaApiKey::max('prioridad') + 1),
        ]);

        return response()->json(['clave' => $this->formato($clave)]);
    }

    public function update(Request $request, IaApiKey $clave): JsonResponse
    {
        $datos = $this->validar($request, false);

        if (blank($datos['api_key'] ?? null)) {
            unset($datos['api_key']);
        }

        $clave->update($datos);

        return response()->json(['clave' => $this->formato($clave->refresh())]);
    }

    public function destroy(IaApiKey $clave): JsonResponse
    {
        $clave->delete();

        return response()->json(['ok' => true]);
    }

    public function probar(IaApiKey $clave, ClienteIa $ia): JsonResponse
    {
        $resultado = $ia->probar($clave);

        return response()->json([...$resultado, 'clave' => $this->formato($clave->refresh())]);
    }

    /**
     * Lista los modelos que el proveedor habilita para la clave escrita (o la guardada, al editar).
     */
    public function modelos(Request $request, ClienteIa $ia): JsonResponse
    {

        $datos = $request->validate([
            'proveedor' => ['required', Rule::in(IaApiKey::PROVEEDORES)],
            'api_key' => ['nullable', 'string', 'max:500'],
            'clave_id' => ['nullable', 'integer'],
            'base_url' => ['nullable', 'url', 'max:255'],
        ]);

        $apiKey = $datos['api_key'] ?? null;

        if (! $apiKey && ! empty($datos['clave_id'])) {
            $apiKey = IaApiKey::query()->whereKey($datos['clave_id'])->first()?->api_key;
        }

        if (! $apiKey) {
            return response()->json(['modelos' => [], 'mensaje' => 'Escribe la API key para ver los modelos disponibles.']);
        }

        try {
            return response()->json(['modelos' => $ia->modelos($datos['proveedor'], $apiKey, $datos['base_url'] ?? null)]);
        } catch (Throwable $e) {
            $mensaje = $e instanceof RequestException
                ? ($e->response->json('error.message') ?? 'La clave no es válida.')
                : 'No se pudo consultar los modelos.';

            return response()->json(['modelos' => [], 'mensaje' => $mensaje], 422);
        }
    }

    /** Quita la marca de agotada (por ejemplo, después de corregir la clave). */
    public function reactivar(IaApiKey $clave): JsonResponse
    {
        $clave->forceFill(['agotada_hasta' => null])->save();

        return response()->json(['clave' => $this->formato($clave->refresh())]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validar(Request $request, bool $nueva): array
    {
        return $request->validate([
            'nombre' => ['required', 'string', 'max:100'],
            'proveedor' => ['required', Rule::in(IaApiKey::PROVEEDORES)],
            'base_url' => ['nullable', 'url', 'max:255'],
            'modelo' => ['required', 'string', 'max:100'],
            'api_key' => [$nueva ? 'required' : 'nullable', 'string', 'max:500'],
            'prioridad' => ['nullable', 'integer', 'min:1', 'max:999'],
            'activo' => ['boolean'],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function formato(IaApiKey $k): array
    {
        $hoy = $k->uso_fecha?->isToday();

        return [
            'id' => $k->id,
            'nombre' => $k->nombre,
            'proveedor' => $k->proveedor,
            'base_url' => $k->base_url,
            'modelo' => $k->modelo,
            'clave' => $k->claveVisible(),
            'prioridad' => $k->prioridad,
            'activo' => $k->activo,
            'agotada_hasta' => $k->agotada_hasta?->isFuture() ? $k->agotada_hasta->format('d/m/Y H:i') : null,
            'consultas_hoy' => $hoy ? $k->consultas_hoy : 0,
            'tokens_hoy' => $hoy ? $k->tokens_hoy : 0,
            'consultas_total' => $k->consultas_total,
            'tokens_total' => $k->tokens_total,
            'ultimo_uso' => $k->ultimo_uso_at?->format('d/m/Y H:i'),
            'ultimo_error' => $k->ultimo_error,
            'ultimo_error_at' => $k->ultimo_error_at?->format('d/m/Y H:i'),
        ];
    }
}
