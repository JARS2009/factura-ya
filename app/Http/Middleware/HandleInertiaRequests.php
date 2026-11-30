<?php

namespace App\Http\Middleware;

use App\Models\Empresa;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();
        $isCentral = ! tenancy()->initialized;

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $user && ! $isCentral ? $user->load('role') : $user,
            ],
            'isCentral' => $isCentral,
            'centralDomain' => config('tenancy.central_domain'),
            // Perezoso: las recargas parciales (router.reload({ only })) no vuelven a calcularlo
            'currentTenant' => fn (): ?array => $this->currentTenant(),
            'sidebarOpen' => $request->cookie('sidebar_state') === 'true',
            // Contexto de empresa + sucursal activa, disponible en todas las páginas del tenant
            'contexto' => fn (): ?array => ! $isCentral && $user ? $this->contexto($user) : null,
            // Cupo de comprobantes y vencimiento del plan del tenant
            'plan' => fn (): ?array => ! $isCentral && $user ? $this->plan() : null,
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
            ],
        ];
    }

    /**
     * @return array{id: string, name: string, subdomain: string|null, email: string|null}|null
     */
    private function currentTenant(): ?array
    {
        if (! tenancy()->initialized) {
            return null;
        }

        /** @var Tenant $tenant */
        $tenant = tenant();

        return [
            'id' => $tenant->id,
            'name' => $tenant->name ?? 'Mi Negocio',
            'subdomain' => $tenant->domains()->value('domain'),
            'email' => $tenant->email,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function contexto(User $user): array
    {
        $empresaId = (int) session('empresa_activa_id');

        return [
            'empresa_id' => session('empresa_activa_id'),
            'empresa_nombre' => session('empresa_activa_nombre'),
            'empresa_logo_url' => $empresaId
                ? Empresa::query()->whereKey($empresaId)->first(['id', 'logo'])?->logo_url
                : null,
            'sucursal_id' => session('sucursal_activa_id'),
            'sucursal_nombre' => session('sucursal_activa_nombre'),
            'tiene_multiples_contextos' => $user->veeTodoElTenant()
                || $user->empresas()->count() > 1
                || $user->sucursales()->count() > 1,
        ];
    }

    /**
     * @return array{
     *     comprobantes_usados: int,
     *     comprobantes_maximo: int|null,
     *     comprobantes_restantes: int|null,
     *     expires_at: string|null,
     *     dias_restantes: int|null,
     * }
     */
    private function plan(): array
    {
        /** @var Tenant $tenant */
        $tenant = tenant();
        $usados = (int) DB::table('document_usage')->value('used');
        $maximo = $tenant->max_documents;

        return [
            'comprobantes_usados' => $usados,
            'comprobantes_maximo' => $maximo,
            'comprobantes_restantes' => $maximo !== null ? max(0, $maximo - $usados) : null,
            'expires_at' => $tenant->expires_at?->format('Y-m-d'),
            'dias_restantes' => $tenant->expires_at !== null
                ? (int) today()->diffInDays($tenant->expires_at, false)
                : null,
        ];
    }
}
