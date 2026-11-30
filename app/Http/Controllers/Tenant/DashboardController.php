<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    /** Panel principal de la empresa y sucursal activas. */
    public function index(): Response
    {
        return Inertia::render('Dashboard');
    }
}
