<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Agency;
use App\Services\DashboardService;
use Illuminate\Http\Request;

/** Métricas del panel de la agencia (SPEC 8.5). */
class DashboardController extends Controller
{
    public function __invoke(Request $request, DashboardService $dashboard)
    {
        return response()->json($dashboard->forAgency(Agency::findOrFail($request->user()->agency_id)));
    }
}
