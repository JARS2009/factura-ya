<?php

use App\Http\Controllers\Context\ContextController;
use App\Http\Controllers\Empresa\EmpresaController;
use App\Http\Controllers\Serie\SerieController;
use App\Http\Controllers\Sucursal\SucursalController;
use App\Http\Controllers\Tenant\DashboardController;
use App\Http\Controllers\User\UserController;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;

/*
|--------------------------------------------------------------------------
| Rutas de tenant
|--------------------------------------------------------------------------
|
| El tenant ya viene inicializado por el middleware global
| InitializeTenancyForTenantHosts, de modo que sesiones, guard y consultas usan
| la base de datos del tenant.
|
*/

Route::middleware([
    PreventAccessFromCentralDomains::class,
    'web',
])->group(function (): void {

    Route::get('/', function () {
        if (! auth()->check()) {
            return redirect()->route('login');
        }

        return redirect()->route(session()->has('sucursal_activa_id') ? 'dashboard' : 'context.select');
    })->name('home');

    // Archivos públicos del tenant (el disco `public` es por tenant, no se sirve por /storage).
    Route::get('tenant-media/{path}/file', function (string $path) {
        abort_unless(Storage::disk('public')->exists($path), 404);

        return Storage::disk('public')->response($path, null, ['Cache-Control' => 'public, max-age=86400']);
    })->where('path', 'empresas/logos/[A-Za-z0-9._-]+')->name('tenant.media');

    Route::middleware(['auth', 'verified'])->group(function (): void {

        // ── Selección de contexto (sin middleware `context`) ─────────────────
        Route::get('context/select', [ContextController::class, 'select'])->name('context.select');
        Route::post('context/store', [ContextController::class, 'store'])->name('context.store');
        Route::post('context/cambiar', [ContextController::class, 'cambiar'])->name('context.cambiar');
        Route::get('context/sucursales/{empresa}', [ContextController::class, 'getSucursales'])
            ->whereNumber('empresa')
            ->name('context.sucursales');

        // Alta y edición de empresas y sucursales: también se usan desde el selector de contexto.
        Route::post('empresas', [EmpresaController::class, 'store'])->name('empresas.store');
        Route::post('empresas/restaurar', [EmpresaController::class, 'restaurar'])->name('empresas.restaurar');
        Route::post('empresas/{empresaId}/restaurar', [EmpresaController::class, 'restaurar'])
            ->whereNumber('empresaId')
            ->name('empresas.restaurar.id');
        Route::put('empresas/{empresa}', [EmpresaController::class, 'update'])->name('empresas.update');
        Route::delete('empresas/{empresa}', [EmpresaController::class, 'destroy'])->name('empresas.destroy');
        Route::post('empresas/{empresa}/configuracion', [EmpresaController::class, 'updateConfiguracion'])
            ->name('empresas.configuracion');

        Route::post('sucursales', [SucursalController::class, 'store'])->name('sucursales.store');
        Route::post('sucursales/restaurar', [SucursalController::class, 'restaurar'])->name('sucursales.restaurar');
        Route::post('sucursales/{sucursalId}/restaurar', [SucursalController::class, 'restaurar'])
            ->whereNumber('sucursalId')
            ->name('sucursales.restaurar.id');
        Route::put('sucursales/{sucursal}', [SucursalController::class, 'update'])->name('sucursales.update');
        Route::delete('sucursales/{sucursal}', [SucursalController::class, 'destroy'])->name('sucursales.destroy');

        // ── Consultas online de RUC (SUNAT), DNI (RENIEC) y verificaciones ───
        Route::middleware('throttle:60,1')->group(function (): void {
            Route::get('api/ruc/{ruc}', [EmpresaController::class, 'consultarRuc'])->name('api.ruc');
            Route::get('api/dni/{dni}', [UserController::class, 'consultarDni'])->name('api.dni');
        });
        Route::get('api/sucursales/verificar', [SucursalController::class, 'verificar'])->name('api.sucursales.verificar');

        // ── Rutas que requieren empresa + sucursal activa ────────────────────
        Route::middleware('context')->group(function (): void {

            Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');

            // ── Empresas, sucursales y series ────────────────────────────────
            Route::middleware('rol:super-admin,administrador')->group(function (): void {
                Route::get('empresas', [EmpresaController::class, 'index'])->name('empresas.index');
                Route::get('empresas/{empresa}', [EmpresaController::class, 'show'])->name('empresas.show');
                Route::get('empresas/{empresa}/sucursales', [EmpresaController::class, 'sucursales'])
                    ->name('empresas.sucursales');
                Route::post('empresas/{empresa}/update-logo', [EmpresaController::class, 'updateLogo'])
                    ->name('empresas.update-logo');

                Route::post('sucursales/{sucursal}/toggle-activo', [SucursalController::class, 'toggleActivo'])
                    ->name('sucursales.toggle-activo');

                // scopeBindings: la serie debe pertenecer a la sucursal de la URL.
                Route::prefix('sucursales/{sucursal}/series')
                    ->name('sucursales.series.')
                    ->scopeBindings()
                    ->group(function (): void {
                        Route::get('/', [SerieController::class, 'listBySucursal'])->name('index');
                        Route::post('/', [SerieController::class, 'store'])->name('store');
                        Route::put('{serie}', [SerieController::class, 'update'])->name('update');
                        Route::post('{serie}/toggle-estado', [SerieController::class, 'toggleEstado'])->name('toggle-estado');
                        Route::delete('{serie}', [SerieController::class, 'destroy'])->name('destroy');
                    });
            });

            // ── Usuarios ─────────────────────────────────────────────────────
            Route::middleware('rol:super-admin')->group(function (): void {
                Route::resource('users', UserController::class)->only(['index', 'store', 'update', 'destroy']);
                Route::post('users/{user}/restore', [UserController::class, 'restore'])
                    ->whereNumber('user')
                    ->name('users.restore');
                Route::post('users/{user}/toggle-activo', [UserController::class, 'toggleActivo'])
                    ->name('users.toggle-activo');
                Route::post('users/{user}/assign-empresas', [UserController::class, 'assignEmpresas'])
                    ->name('users.assign-empresas');
                Route::post('users/{user}/assign-sucursales', [UserController::class, 'assignSucursales'])
                    ->name('users.assign-sucursales');
                Route::get('api/users/empresas', [UserController::class, 'getEmpresas'])->name('users.empresas');
                Route::get('api/users/sucursales-by-empresa/{empresa}', [UserController::class, 'getSucursalesByEmpresa'])
                    ->whereNumber('empresa')
                    ->name('users.sucursales-by-empresa');
            });
        });
    });
});
