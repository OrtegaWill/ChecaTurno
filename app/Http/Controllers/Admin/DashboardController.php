<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SecurityEvent;
use App\Support\DashboardCards;
use Illuminate\View\View;

final class DashboardController extends Controller
{
    public function __invoke(): View
    {
        return view('admin.dashboard', [
            'cards' => DashboardCards::cards(request()->user()),
            'alerts' => DashboardCards::alerts(request()->user()),
            'recentSecurityEvents' => SecurityEvent::latest('id')->limit(5)->get(),
        ]);
    }
}
