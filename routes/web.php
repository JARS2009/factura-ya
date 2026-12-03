<?php

use App\Http\Controllers\Admin\IaApiKeyController;
use App\Http\Controllers\Admin\PlatformSettingController;
use App\Http\Controllers\Admin\TenantController;
use App\Http\Controllers\Admin\TenantUserController;
use App\Http\Controllers\WhatsApp\WhatsAppWebhookController;
use App\Models\PlatformSetting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

/*
|--------------------------------------------------------------------------
| Rutas centrales
|--------------------------------------------------------------------------
|
| 1. admin.CENTRAL_DOMAIN: panel del administrador de la plataforma (tenants).
| 2. CENTRAL_DOMAIN: página pública.
| 3. {subdominio}.CENTRAL_DOMAIN: la aplicación de cada cliente (routes/tenant.php).
|
*/

$centralDomain = config('tenancy.central_domain');
$adminDomain = config('tenancy.admin_domain');

Route::domain($adminDomain)->group(function (): void {
    Route::get('/', fn () => redirect()->route('admin.tenants.index'))->name('admin.home');

    Route::middleware('auth')->prefix('admin')->name('admin.')->group(function (): void {
        Route::resource('tenants', TenantController::class)->except(['show', 'create']);
        Route::post('tenants/{tenant}/toggle', [TenantController::class, 'toggle'])->name('tenants.toggle');
        Route::post('tenants/{tenant}/users', [TenantUserController::class, 'store'])->name('tenants.users.store');
        Route::put('tenants/{tenant}/users/{user}', [TenantUserController::class, 'update'])->name('tenants.users.update');
        Route::post('tenants/{tenant}/users/{user}/toggle', [TenantUserController::class, 'toggle'])->name('tenants.users.toggle');
        Route::delete('tenants/{tenant}/users/{user}', [TenantUserController::class, 'destroy'])->name('tenants.users.destroy');
        Route::get('api/dni/{dni}', [TenantController::class, 'consultarDni'])
            ->middleware('throttle:30,1')
            ->name('api.dni');

        Route::get('configuracion', [PlatformSettingController::class, 'edit'])->name('configuracion.edit');
        Route::put('configuracion', [PlatformSettingController::class, 'update'])->name('configuracion.update');
        Route::delete('configuracion/{clave}', [PlatformSettingController::class, 'destroy'])
            ->whereIn('clave', PlatformSetting::CLAVES)
            ->name('configuracion.destroy');

        // Claves de IA (Gemini y compatibles con OpenAI) para todos los clientes.
        Route::get('ia', [IaApiKeyController::class, 'index'])->name('ia.index');
        Route::post('ia/modelos', [IaApiKeyController::class, 'modelos'])->middleware('throttle:30,1')->name('ia.modelos');
        Route::post('ia/claves', [IaApiKeyController::class, 'store'])->name('ia.claves.store');
        Route::put('ia/claves/{clave}', [IaApiKeyController::class, 'update'])->name('ia.claves.update');
        Route::delete('ia/claves/{clave}', [IaApiKeyController::class, 'destroy'])->name('ia.claves.destroy');
        Route::post('ia/claves/{clave}/probar', [IaApiKeyController::class, 'probar'])->middleware('throttle:20,1')->name('ia.claves.probar');
        Route::post('ia/claves/{clave}/reactivar', [IaApiKeyController::class, 'reactivar'])->name('ia.claves.reactivar');
    });
});

Route::domain($centralDomain)->group(function () use ($adminDomain): void {
    Route::get('/', fn () => Inertia::render('Welcome'))->name('landing');

    // Mensajes del servicio de WhatsApp: sin sesión, se valida con la firma HMAC.
    Route::post('webhooks/whatsapp', WhatsAppWebhookController::class)
        ->middleware('throttle:240,1')
        ->name('webhooks.whatsapp');

    // El panel vive en el subdominio admin.
    Route::get('login', function (Request $request) use ($adminDomain) {
        $port = in_array((int) $request->getPort(), [80, 443], true) ? '' : ':'.$request->getPort();

        return redirect()->away($request->getScheme().'://'.$adminDomain.$port.'/login');
    });
});

require __DIR__.'/settings.php';
