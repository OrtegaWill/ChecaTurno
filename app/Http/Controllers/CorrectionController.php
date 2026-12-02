<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Corrections\ProposeCorrection;
use App\Actions\Corrections\ReviewCorrection;
use App\Enums\CorrectionType;
use App\Enums\PunchEvent;
use App\Models\AttendanceCorrection;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Support\CompanyTime;
use App\Support\Reports\PayrollExports;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Correcciones auditables de checadas (SPEC-06 §7). El supervisor propone sobre su equipo; el administrador aprueba.
 * La checada original nunca se modifica: aquí solo se ve, se tacha (si fue anulada) o se complementa.
 */
final class CorrectionController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $ids = Employee::query()->inScopeOf($user, 'corrections.propose', false)->select('id');

        return view('corrections.index', [
            'pending' => AttendanceCorrection::query()->with(['employee', 'creator', 'record'])->whereIn('employee_id', $ids)->where('status', AttendanceCorrection::PENDING)->oldest()->get(),
            'history' => AttendanceCorrection::query()->with(['employee', 'creator', 'approver'])->whereIn('employee_id', $ids)->where('status', '!=', AttendanceCorrection::PENDING)->latest('approved_at')->limit(30)->get(),
            'employees' => Employee::query()->inScopeOf($user, 'corrections.propose', false)->orderBy('last_name')->orderBy('first_name')->get(),
            'today' => CompanyTime::now()->toDateString(),
        ]);
    }

    public function search(Request $request): RedirectResponse
    {
        $data = $request->validate(['employee_id' => ['required', 'integer'], 'date' => ['required', 'date_format:Y-m-d']]);

        return redirect()->route('corrections.day', [$this->employee($request, (int) $data['employee_id']), $data['date']]);
    }

    /** RN-COR-05: original, corrección, autor, aprobador y motivo, todo visible para el día. */
    public function day(Request $request, int $employee, string $date): View
    {
        $found = $this->employee($request, $employee);

        $records = AttendanceRecord::query()->with(['corrections.creator', 'corrections.approver'])
            ->where('employee_id', $found->id)->where('local_work_date', $date)->orderBy('recorded_at')->orderBy('id')->get();
        $effectiveIds = AttendanceRecord::query()->effective()->where('employee_id', $found->id)->where('local_work_date', $date)->pluck('id')->all();

        return view('corrections.day', [
            'employee' => $found,
            'date' => $date,
            'records' => $records,
            'effectiveIds' => $effectiveIds,
            'corrections' => AttendanceCorrection::query()->with(['creator', 'approver', 'record'])->where('employee_id', $found->id)->where('work_date', $date)->latest('id')->get(),
            'types' => CorrectionType::cases(),
            'events' => PunchEvent::cases(),
            'canApprove' => $request->user()->can('corrections.approve'),
            'exportNotice' => PayrollExports::noticeFor($found->id, $date), // RN-COR-06
        ]);
    }

    public function store(Request $request, int $employee, string $date, ProposeCorrection $propose): RedirectResponse
    {
        $found = $this->employee($request, $employee);
        $data = $request->validate([
            'correction_type' => ['required', Rule::enum(CorrectionType::class)],
            'attendance_record_id' => ['nullable', 'integer'],
            'event_type' => ['nullable', Rule::enum(PunchEvent::class)],
            'recorded_at' => ['nullable', 'date_format:Y-m-d\TH:i'],
            'reason' => ['required', 'string', 'min:'.ProposeCorrection::MIN_REASON, 'max:500'],
        ]);

        $result = $this->attempt(fn () => $propose->handle(
            $request->user(), $found, $date, CorrectionType::from($data['correction_type']), $data['reason'],
            isset($data['attendance_record_id']) ? (int) $data['attendance_record_id'] : null,
            isset($data['event_type']) ? PunchEvent::from($data['event_type']) : null,
            isset($data['recorded_at']) ? str_replace('T', ' ', $data['recorded_at']) : null,
        ), $request->user()->can('corrections.approve')
            ? 'Corrección aplicada: se aprobó en el mismo acto y quedó en auditoría.'.self::exportedSuffix($found->id, $date)
            : 'Corrección propuesta. Queda pendiente de aprobación del administrador.'.self::exportedSuffix($found->id, $date));

        return $result;
    }

    public function approve(Request $request, int $correction, ReviewCorrection $review): RedirectResponse
    {
        $found = AttendanceCorrection::query()->findOrFail($correction);
        $data = $request->validate(['comment' => ['nullable', 'string', 'max:500']]);

        return $this->attempt(
            fn () => $review->approve($request->user(), $found, $data['comment'] ?? null),
            'Corrección aprobada.'.self::exportedSuffix($found->employee_id, $found->work_date->toDateString()),
        );
    }

    public function reject(Request $request, int $correction, ReviewCorrection $review): RedirectResponse
    {
        $found = AttendanceCorrection::query()->findOrFail($correction);
        $data = $request->validate(['comment' => ['required', 'string', 'max:500']]);

        return $this->attempt(fn () => $review->reject($request->user(), $found, $data['comment']), 'Corrección rechazada.');
    }

    /** RN-COR-06: el aviso «este periodo ya fue exportado» se añade al mensaje de éxito; la corrección se permite. */
    private static function exportedSuffix(int $employeeId, string $date): string
    {
        $notice = PayrollExports::noticeFor($employeeId, $date);

        return $notice === null ? '' : ' '.$notice;
    }

    /** Empleado dentro del alcance para proponer correcciones; fuera del alcance, 404. */
    private function employee(Request $request, int $id): Employee
    {
        $found = Employee::query()->inScopeOf($request->user(), 'corrections.propose', false)->findOrFail($id);
        Gate::authorize('proposeCorrection', $found);

        return $found;
    }
}
