<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\RequestStatus;
use App\Models\Employee;
use App\Models\PermissionRequest;
use App\Models\VacationRequest;
use App\Support\CompanyTime;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Calendario de ausencias: quién no está cada día por vacaciones o permisos aprobados (RF-VAC-08). */
final class VacationCalendarController extends Controller
{
    public function __invoke(Request $request): View
    {
        $month = (string) $request->query('mes', CompanyTime::now()->format('Y-m'));
        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) !== 1) {
            $month = CompanyTime::now()->format('Y-m');
        }
        $first = CarbonImmutable::parse($month.'-01', CompanyTime::timezone());
        $last = $first->endOfMonth();

        $ids = Employee::query()->inScopeOf($request->user(), 'requests.review')->select('id');

        $vacations = VacationRequest::query()->with('employee')->whereIn('employee_id', $ids)->where('status', RequestStatus::Approved->value)
            ->whereDate('start_date', '<=', $last->toDateString())->whereDate('end_date', '>=', $first->toDateString())->get();
        $permissions = PermissionRequest::query()->with('employee')->whereIn('employee_id', $ids)->where('status', RequestStatus::Approved->value)
            ->where('start_at', '<=', $last->endOfDay()->utc())->where('end_at', '>=', $first->startOfDay()->utc())->get();

        /** @var array<string, list<string>> $days */
        $days = [];
        foreach ($vacations as $v) {
            for ($d = max($first, CarbonImmutable::parse($v->start_date->toDateString())); $d->lte(min($last, CarbonImmutable::parse($v->end_date->toDateString()))); $d = $d->addDay()) {
                $days[$d->toDateString()][] = $v->employee->fullName().' (vacaciones)';
            }
        }
        foreach ($permissions as $p) {
            $from = CompanyTime::toLocal($p->start_at)->startOfDay();
            $to = CompanyTime::toLocal($p->end_at)->startOfDay();
            for ($d = max($first, $from); $d->lte(min($last, $to)); $d = $d->addDay()) {
                $days[$d->toDateString()][] = $p->employee->fullName().' (permiso '.mb_strtolower($p->permission_type->label()).', '.CompanyTime::toLocal($p->start_at)->format('H:i').'–'.CompanyTime::toLocal($p->end_at)->format('H:i').')';
            }
        }
        ksort($days);

        return view('requests.calendar', [
            'month' => $first,
            'days' => $days,
            'previous' => $first->subMonth()->format('Y-m'),
            'next' => $first->addMonth()->format('Y-m'),
        ]);
    }
}
