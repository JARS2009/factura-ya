<?php

use App\Http\Middleware\EnsureBelongsToActiveSucursal;
use App\Http\Middleware\EnsureContextSelected;
use App\Http\Middleware\EnsureTenantIsActive;
use App\Http\Middleware\EnsureUserHasRole;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\InitializeTenancyForTenantHosts;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Stancl\Tenancy\Exceptions\NotASubdomainException;
use Stancl\Tenancy\Exceptions\TenantCouldNotBeIdentifiedOnDomainException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->redirectUsersTo(
            fn (Request $request) => in_array($request->getHost(), config('tenancy.central_domains'), true)
                ? route('admin.tenants.index')
                : '/dashboard',
        );

        $middleware->redirectGuestsTo('/login');

        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        // Los llaman Facturalo y el servicio de WhatsApp desde fuera: se validan con su firma HMAC.
        $middleware->preventRequestForgery(except: ['webhooks/facturalo/*', 'webhooks/whatsapp']);

        // Antes del enrutamiento: ver InitializeTenancyForTenantHosts.
        $middleware->append(InitializeTenancyForTenantHosts::class);

        $middleware->web(append: [
            EnsureTenantIsActive::class,
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        $middleware->alias([
            'context' => EnsureContextSelected::class,
            'sucursal.owns' => EnsureBelongsToActiveSucursal::class,
            'rol' => EnsureUserHasRole::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Las claves de SUNAT nunca deben quedar en la sesión tras un error de validación.
        $exceptions->dontFlash(['sol_clave', 'certificado_password', 'client_secret', 'client_secret_gre']);
        $exceptions->dontFlash(['facturalo_user_token', 'apiperu_token']);

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || ($request->expectsJson() && ! $request->header('X-Inertia')),
        );

        // Un host sin tenant registrado no existe.
        $exceptions->map(
            TenantCouldNotBeIdentifiedOnDomainException::class,
            fn (TenantCouldNotBeIdentifiedOnDomainException $e) => new NotFoundHttpException(previous: $e),
        );
        $exceptions->map(
            NotASubdomainException::class,
            fn (NotASubdomainException $e) => new NotFoundHttpException(previous: $e),
        );
    })->create();
