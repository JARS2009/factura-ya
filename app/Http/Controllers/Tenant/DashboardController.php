<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Services\Tenant\TenantPlanService;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    /** Panel principal de la empresa y sucursal activas. */
    public function index(TenantPlanService $planService): Response
    {
        return Inertia::render('Dashboard', [
            'comprobantes' => $planService->cupoComprobantes(tenant()),
        ]);
    }
}
