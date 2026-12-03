<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Http\Requests\User\AssignEmpresasRequest;
use App\Http\Requests\User\AssignSucursalesRequest;
use App\Http\Requests\User\StoreUserRequest;
use App\Http\Requests\User\UpdateUserRequest;
use App\Models\User;
use App\Services\Tenant\TenantPlanService;
use App\Services\User\UserService;
use App\Services\WhatsApp\VinculoWhatsAppService;
use App\Services\WhatsApp\WhatsAppException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    public function __construct(
        private readonly UserService $userService,
    ) {}

    public function index(Request $request, TenantPlanService $planService): Response
    {
        return Inertia::render('users/Index', [
            'users' => $this->userService->listarPaginado($request),
            'roles' => $this->userService->getRoles(),
            'empresas' => $this->userService->getEmpresas(),
            'filters' => $request->only('search', 'estado'),
            'conteos' => $this->userService->contarPorEstado(),
            'cupo' => $planService->cupoUsuarios(tenant()),
        ]);
    }

    public function store(StoreUserRequest $request): RedirectResponse
    {
        $this->userService->crear($request->toDTO());

        return redirect()->route('users.index')
            ->with('success', 'Usuario creado correctamente.');
    }

    public function update(UpdateUserRequest $request, User $user): RedirectResponse
    {
        $this->userService->actualizar($user, $request->toDTO());

        return redirect()->route('users.index')
            ->with('success', 'Usuario actualizado correctamente.');
    }

    public function restore(int $user): RedirectResponse
    {
        $this->userService->restaurar(User::onlyTrashed()->findOrFail($user));

        return back()->with('success', 'Usuario restaurado correctamente.');
    }

    public function toggleActivo(Request $request, User $user): RedirectResponse
    {
        if ($user->id === $request->user()?->id) {
            return back()->with('error', 'No puedes desactivar tu propia cuenta.');
        }

        $user = $this->userService->alternarActivo($user);

        return back()->with(
            'success',
            $user->is_active ? 'Usuario activado correctamente.' : 'Usuario desactivado correctamente.',
        );
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        if ($user->id === $request->user()?->id) {
            return back()->with('error', 'No puedes eliminar tu propia cuenta.');
        }

        $this->userService->eliminar($user);

        return redirect()->route('users.index')
            ->with('success', 'Usuario eliminado correctamente.');
    }

    public function assignEmpresas(AssignEmpresasRequest $request, User $user): RedirectResponse
    {
        $this->userService->asignarEmpresas($user, $request->validated('empresa_ids'));

        return redirect()->route('users.index')
            ->with('success', 'Empresas asignadas correctamente.');
    }

    public function assignSucursales(AssignSucursalesRequest $request, User $user): RedirectResponse
    {
        $this->userService->asignarSucursales($user, $request->validated('sucursal_ids'));

        return redirect()->route('users.index')
            ->with('success', 'Sucursales asignadas correctamente.');
    }

    /** Escribe al celular del usuario para que confirme el vínculo respondiendo SI. */
    public function conectarWhatsapp(User $user, VinculoWhatsAppService $whatsapp): RedirectResponse
    {
        try {
            $whatsapp->conectar($user);
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first());
        } catch (WhatsAppException $e) {
            return back()->with('error', "No se pudo enviar el mensaje: {$e->getMessage()}");
        }

        return back()->with('success', 'Le enviamos un WhatsApp: el usuario debe responder SI para terminar de conectar.');
    }

    public function desconectarWhatsapp(User $user, VinculoWhatsAppService $whatsapp): RedirectResponse
    {
        $whatsapp->desconectar($user);

        return back()->with('success', 'WhatsApp desconectado.');
    }

    /** Devuelve todas las empresas activas para el formulario de asignación. */
    public function getEmpresas(): JsonResponse
    {
        return response()->json($this->userService->getEmpresas());
    }

    /** Devuelve las sucursales de una empresa específica. */
    public function getSucursalesByEmpresa(int $empresa): JsonResponse
    {
        return response()->json($this->userService->getSucursalesByEmpresa($empresa));
    }

    /**
     * Consulta online a RENIEC (vía ApiPeru) los datos de una persona por su DNI.
     */
    public function consultarDni(string $dni): JsonResponse
    {
        return response()->json($this->userService->consultarDni($dni));
    }
}
