<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Actions\Settings\UpdateSettings;
use App\Http\Controllers\Controller;
use App\Http\Requests\SettingsRequest;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** Administración → Configuración (SPEC-03 §6, permiso settings.manage). */
final class SettingsController extends Controller
{
    public function edit(): View
    {
        $values = [];
        foreach (array_keys(UpdateSettings::KEYS) as $key) {
            $values[$key] = Settings::get($key);
        }

        return view('admin.settings.edit', [
            'values' => $values,
            'mealBreak' => Settings::mealBreakEnabled(),
            'mealBreakPending' => Settings::get('meal_break_pending') !== null && Settings::get('meal_break_pending') !== ''
                && (bool) Settings::get('meal_break_pending') !== Settings::mealBreakEnabled()
                ? ['value' => (bool) Settings::get('meal_break_pending'), 'from' => Settings::get('meal_break_effective_from')]
                : null,
            'timezones' => SettingsRequest::TIMEZONES,
        ]);
    }

    public function update(SettingsRequest $request, UpdateSettings $action): RedirectResponse
    {
        $action->handle($request->validated());

        return redirect()->route('admin.settings.edit')->with('status', 'Configuración guardada.');
    }
}
