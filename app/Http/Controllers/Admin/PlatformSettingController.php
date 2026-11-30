<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Platform\UpdatePlatformSettingsRequest;
use App\Services\Platform\PlatformSettingService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class PlatformSettingController extends Controller
{
    public function __construct(private readonly PlatformSettingService $settings) {}

    public function edit(): Response
    {
        return Inertia::render('admin/configuracion/Index', [
            'estado' => $this->settings->estado(),
        ]);
    }

    public function update(UpdatePlatformSettingsRequest $request): RedirectResponse
    {
        $this->settings->guardar($request->validated());

        return redirect()
            ->route('admin.configuracion.edit')
            ->with('success', 'Configuración guardada.');
    }

    public function destroy(string $clave): RedirectResponse
    {
        $this->settings->quitar($clave);

        return redirect()
            ->route('admin.configuracion.edit')
            ->with('success', 'Token eliminado del panel.');
    }
}
