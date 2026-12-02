<?php

declare(strict_types=1);

namespace App\Http\Controllers\Supervisor;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Support\DashboardCards;
use Illuminate\View\View;

/** Panel de equipo (RF-DASH-03), limitado a los empleados con supervisor_id = su ficha. */
final class DashboardController extends Controller
{
    public function __invoke(): View
    {
        return view('supervisor.dashboard', [
            'cards' => DashboardCards::cards(request()->user()),
            'alerts' => DashboardCards::alerts(request()->user()),
            'teamSize' => Employee::query()->visibleTo(request()->user())->where('status', 'ACTIVE')->count(),
        ]);
    }
}
