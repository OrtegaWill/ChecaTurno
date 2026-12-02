<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\HolidayRequest;
use App\Models\Holiday;
use App\Support\Audit;
use App\Support\CompanyTime;
use App\Support\MandatoryHolidays;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Calendario de festivos (SPEC-03 §5, permiso holidays.manage). */
final class HolidayController extends Controller
{
    public function index(Request $request): View
    {
        $year = (int) $request->query('year', CompanyTime::now()->year);

        return view('admin.holidays.index', [
            'year' => $year,
            'holidays' => Holiday::whereYear('holiday_date', $year)->orderBy('holiday_date')->get(),
            'edit' => $request->query('edit') ? Holiday::find($request->query('edit')) : null,
        ]);
    }

    public function store(HolidayRequest $request): RedirectResponse
    {
        $holiday = DB::transaction(function () use ($request): Holiday {
            $holiday = Holiday::create($request->validated() + ['is_paid' => $request->boolean('is_paid'), 'created_by_user_id' => Auth::id()]);
            Audit::record('holiday.created', $holiday, null, $request->validated());

            return $holiday;
        });

        return redirect()->route('admin.holidays.index', ['year' => $holiday->holiday_date->year])->with('status', 'Festivo agregado.');
    }

    public function update(HolidayRequest $request, Holiday $holiday): RedirectResponse
    {
        DB::transaction(function () use ($request, $holiday): void {
            $old = $holiday->only(['holiday_date', 'name', 'is_paid']);
            $holiday->update($request->validated() + ['is_paid' => $request->boolean('is_paid')]);
            Audit::record('holiday.updated', $holiday, $old, $holiday->only(['holiday_date', 'name', 'is_paid']));
        });

        return redirect()->route('admin.holidays.index', ['year' => $holiday->holiday_date->year])->with('status', 'Festivo actualizado.');
    }

    public function destroy(Holiday $holiday): RedirectResponse
    {
        DB::transaction(function () use ($holiday): void {
            Audit::record('holiday.deleted', $holiday, $holiday->only(['holiday_date', 'name', 'is_paid']));
            $holiday->delete();
        });

        return redirect()->route('admin.holidays.index', ['year' => $holiday->holiday_date->year])->with('status', 'Festivo eliminado.');
    }

    /** RF-FES-02: siembra los festivos obligatorios del año sin duplicar fechas existentes. */
    public function seed(Request $request): RedirectResponse
    {
        $year = (int) $request->validate(['year' => ['required', 'integer', 'between:2024,2100']])['year'];

        $created = DB::transaction(function () use ($year): int {
            $created = 0;
            foreach (MandatoryHolidays::forYear($year) as $date => $name) {
                $holiday = Holiday::firstOrCreate(['holiday_date' => $date], ['name' => $name, 'is_paid' => true, 'created_by_user_id' => Auth::id()]);
                $created += $holiday->wasRecentlyCreated ? 1 : 0;
            }
            Audit::record('holiday.seeded', null, null, ['year' => $year, 'created' => $created]);

            return $created;
        });

        return redirect()->route('admin.holidays.index', ['year' => $year])->with('status', "Festivos {$year}: {$created} agregados.");
    }
}
