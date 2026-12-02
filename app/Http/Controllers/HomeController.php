<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class HomeController extends Controller
{
    /** Envía a cada rol a su inicio. */
    public function __invoke(Request $request): RedirectResponse
    {
        return redirect()->route($request->user()->roleName()->homeRoute());
    }
}
