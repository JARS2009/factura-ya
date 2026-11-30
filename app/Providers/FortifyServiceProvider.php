<?php

namespace App\Providers;

use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\ResetUserPassword;
use App\Models\Empresa;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Laravel\Fortify\Contracts\LoginResponse;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Tras el login: panel de tenants en el dominio central; selector de empresa/sucursal en un tenant.
        $redirect = new class implements LoginResponse, TwoFactorLoginResponse
        {
            public function toResponse($request)
            {
                $request->session()->forget('url.intended');

                if ($request->wantsJson()) {
                    return response()->json(['two_factor' => false]);
                }

                return in_array($request->getHost(), config('tenancy.central_domains'), true)
                    ? redirect()->route('admin.tenants.index')
                    : redirect()->route('context.select');
            }
        };

        $this->app->instance(LoginResponse::class, $redirect);
        $this->app->instance(TwoFactorLoginResponse::class, $redirect);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureAuthentication();
        $this->configureActions();
        $this->configureViews();
        $this->configureRateLimiting();
    }

    /**
     * En un tenant se ingresa con el DNI (número de documento) o el correo;
     * en el dominio central, solo con el correo.
     */
    private function configureAuthentication(): void
    {
        Fortify::authenticateUsing(function (Request $request): User {
            $login = trim((string) $request->input(Fortify::username()));
            $isTenant = tenancy()->initialized;

            $user = User::query()
                ->where(function ($query) use ($login, $isTenant): void {
                    $query->whereRaw('LOWER(email) = ?', [Str::lower($login)]);

                    if ($isTenant) {
                        $query->orWhere('num_doc', $login);
                    }
                })
                ->first();

            // Mismo mensaje para usuario inexistente y contraseña errónea: no revela qué DNI existen.
            if (! $user || ! Hash::check((string) $request->input('password'), $user->password)) {
                throw ValidationException::withMessages([
                    Fortify::username() => [__('auth.failed')],
                ]);
            }

            if (! $user->is_active) {
                throw ValidationException::withMessages([
                    Fortify::username() => ['El usuario se encuentra inactivo en el sistema.'],
                ]);
            }

            return $user;
        });
    }

    /**
     * Configure Fortify actions.
     */
    private function configureActions(): void
    {
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::createUsersUsing(CreateNewUser::class);
    }

    /**
     * Configure Fortify views.
     */
    private function configureViews(): void
    {
        Fortify::loginView(fn (Request $request) => Inertia::render('auth/Login', [
            'canResetPassword' => Features::enabled(Features::resetPasswords()),
            'status' => $request->session()->get('status'),
            'empresaAcceso' => $this->empresaAcceso(),
        ]));

        Fortify::resetPasswordView(fn (Request $request) => Inertia::render('auth/ResetPassword', [
            'email' => $request->email,
            'token' => $request->route('token'),
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]));

        Fortify::requestPasswordResetLinkView(fn (Request $request) => Inertia::render('auth/ForgotPassword', [
            'status' => $request->session()->get('status'),
        ]));

        Fortify::verifyEmailView(fn (Request $request) => Inertia::render('auth/VerifyEmail', [
            'status' => $request->session()->get('status'),
        ]));

        Fortify::twoFactorChallengeView(fn () => Inertia::render('auth/TwoFactorChallenge'));

        Fortify::confirmPasswordView(fn () => Inertia::render('auth/ConfirmPassword'));
    }

    /**
     * Logo de la primera empresa del cliente, para mostrarlo en el inicio de sesión.
     *
     * @return array{nombre: string, logo_url: string}|null
     */
    private function empresaAcceso(): ?array
    {
        if (! tenancy()->initialized) {
            return null;
        }

        $empresa = Empresa::query()
            ->where('is_active', true)
            ->oldest('id')
            ->first(['id', 'nombre', 'logo']);

        return $empresa?->logo_url
            ? ['nombre' => $empresa->nombre, 'logo_url' => $empresa->logo_url]
            : null;
    }

    /**
     * Configure rate limiting.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by($request->session()->get('login.id'));
        });

        RateLimiter::for('login', function (Request $request) {
            $throttleKey = Str::transliterate(Str::lower($request->input(Fortify::username())).'|'.$request->ip());

            return Limit::perMinute(5)->by($throttleKey);
        });

        RateLimiter::for('passkeys', function (Request $request) {
            return Limit::perMinute(10)->by(
                ($request->input('credential.id') ?: $request->session()->getId()).'|'.$request->ip(),
            );
        });
    }
}
