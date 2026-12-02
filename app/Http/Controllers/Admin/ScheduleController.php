<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Actions\Schedules\SaveSchedule;
use App\Http\Controllers\Controller;
use App\Http\Requests\ScheduleRequest;
use App\Models\WorkSchedule;
use App\Support\CompanyTime;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** Horarios laborales (SPEC-03 §4, permiso schedules.manage). */
final class ScheduleController extends Controller
{
    /** RN-HOR-01: advertencia informativa; la jornada semanal máxima diurna vigente es 48 h (a confirmar con asesoría). */
    public const WEEKLY_HOURS_WARNING = 48;

    public function index(): View
    {
        return view('admin.schedules.index', [
            'schedules' => WorkSchedule::with('days')->withCount('assignments')->orderBy('name')->get(),
            'warningHours' => self::WEEKLY_HOURS_WARNING,
        ]);
    }

    public function create(): View
    {
        return view('admin.schedules.create', [
            'schedule' => new WorkSchedule(['late_tolerance_minutes' => Settings::get('late_tolerance_default_minutes', 10), 'is_active' => true]),
            'days' => [],
            'locked' => false,
        ]);
    }

    public function store(ScheduleRequest $request, SaveSchedule $action): RedirectResponse
    {
        $schedule = $action->handle($request->scheduleData());

        return redirect()->route('admin.schedules.index')->with('status', $this->saved($schedule, 'Horario creado.'));
    }

    public function edit(WorkSchedule $schedule): View
    {
        $schedule->load('days');

        return view('admin.schedules.edit', [
            'schedule' => $schedule,
            'days' => $schedule->days->keyBy('iso_weekday'),
            'locked' => $schedule->hasHistory(CompanyTime::now()->toDateString()),
        ]);
    }

    public function update(ScheduleRequest $request, WorkSchedule $schedule, SaveSchedule $action): RedirectResponse
    {
        $schedule = $action->handle($request->scheduleData(), $schedule);

        return redirect()->route('admin.schedules.index')->with('status', $this->saved($schedule, 'Horario actualizado.'));
    }

    public function duplicate(WorkSchedule $schedule, SaveSchedule $action): RedirectResponse
    {
        $copy = $action->duplicate($schedule->load('days'));

        return redirect()->route('admin.schedules.edit', $copy)->with('status', 'Copia creada. Ajusta lo que necesites.');
    }

    private function saved(WorkSchedule $schedule, string $message): string
    {
        $schedule->loadMissing('days');

        return $schedule->weeklyHours() > self::WEEKLY_HOURS_WARNING
            ? "{$message} Aviso: suma {$schedule->weeklyHours()} h semanales, más del máximo de ".self::WEEKLY_HOURS_WARNING.' h; revisa la jornada legal vigente.'
            : $message;
    }
}
