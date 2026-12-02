<?php

declare(strict_types=1);

namespace App\Http\Controllers\Supervisor;

use App\Http\Controllers\Controller;
use App\Support\DashboardCards;
use Illuminate\View\View;

/** Panel de equipo (RF-DASH-03). El filtrado por equipo se conecta en la Fase 3 (employees.supervisor_id). */
final class DashboardController extends Controller
{
    public function __invoke(): View
    {
        return view('supervisor.dashboard', ['cards' => DashboardCards::cards()]);
    }
}
