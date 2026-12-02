<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/** RF-AUT-03: cambio de contraseña con la contraseña actual (permiso account.manage). */
final class AccountController extends Controller
{
    public function show(): View
    {
        return view('account.show');
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::defaults(), 'different:current_password'],
        ]);

        $user = $request->user();
        $user->forceFill(['password' => $data['password']])->save();
        Auth::logoutOtherDevices($data['password']);
        Audit::record('auth.password_changed', $user);

        return back()->with('status', 'Tu contraseña se actualizó.');
    }
}
