<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Incidents\CreateManualIncident;
use App\Actions\Incidents\ReviewIncident;
use App\Enums\IncidentStatus;
use App\Enums\JustificationType;
use App\Exceptions\RequestRejected;
use App\Models\AttendanceIncident;
use App\Models\Employee;
use App\Models\IncidentType;
use App\Support\CompanyTime;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Bandeja de incidencias (RF-INC-01 a RF-INC-04). Todo se consulta con `visibleTo`: una incidencia fuera del
 * alcance del usuario responde 404.
 */
final class IncidentController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $status = (string) $request->query('estado', IncidentStatus::Open->value); // la bandeja abre con las pendientes

        $incidents = AttendanceIncident::query()->visibleTo($user)->with(['employee', 'type'])
            ->when($status !== 'ALL' && IncidentStatus::tryFrom($status) !== null, fn ($q) => $q->where('status', $status))
            ->when($request->filled('empleado'), fn ($q) => $q->where('employee_id', (int) $request->query('empleado')))
            ->when($request->filled('tipo'), fn ($q) => $q->where('incident_type_id', (int) $request->query('tipo')))
            ->when($request->filled('desde'), fn ($q) => $q->whereDate('incident_date', '>=', (string) $request->query('desde')))
            ->when($request->filled('hasta'), fn ($q) => $q->whereDate('incident_date', '<=', (string) $request->query('hasta')))
            ->orderByDesc('incident_date')->orderByDesc('id')->paginate(25)->withQueryString();

        return view('incidents.index', [
            'incidents' => $incidents,
            'status' => $status,
            'statuses' => IncidentStatus::cases(),
            'types' => IncidentType::query()->orderBy('name')->get(),
            'employees' => $user->permissionScope('incidents.view') === 'own' ? collect()
                : Employee::query()->inScopeOf($user, 'incidents.view')->orderBy('last_name')->orderBy('first_name')->get(),
            'filters' => $request->only(['empleado', 'tipo', 'desde', 'hasta']),
        ]);
    }

    public function show(Request $request, int $incident): View
    {
        $found = AttendanceIncident::query()->visibleTo($request->user())
            ->with(['employee', 'type', 'reviewer', 'creator', 'vacationRequest', 'permissionRequest'])->findOrFail($incident);

        return view('incidents.show', [
            'incident' => $found,
            'canReview' => $found->status === IncidentStatus::Open && $request->user()->can('reviewIncident', $found->employee),
            'canCorrect' => $request->user()->can('proposeCorrection', $found->employee),
            'justifications' => JustificationType::cases(),
        ]);
    }

    public function create(Request $request): View
    {
        return view('incidents.create', [
            'employees' => Employee::query()->inScopeOf($request->user(), 'incidents.create', false)->orderBy('last_name')->orderBy('first_name')->get(),
            'types' => IncidentType::query()->where('is_active', true)->where('is_system_generated', false)->orderBy('name')->get(),
            'today' => CompanyTime::now()->toDateString(),
        ]);
    }

    public function store(Request $request, CreateManualIncident $create): RedirectResponse
    {
        $data = $request->validate([
            'employee_id' => ['required', 'integer', 'exists:employees,id'],
            'incident_type_id' => ['required', 'integer'],
            'incident_date' => ['required', 'date_format:Y-m-d'],
            'description' => ['required', 'string', 'max:1000'],
        ]);
        $employee = Employee::query()->findOrFail($data['employee_id']);
        Gate::authorize('createIncident', $employee);

        try {
            $incident = $create->handle($request->user(), $employee, (int) $data['incident_type_id'], $data['incident_date'], $data['description']);
        } catch (RequestRejected $e) {
            return back()->withInput()->withErrors(['action' => $e->getMessage()]);
        }

        return redirect()->route('incidents.show', $incident)->with('status', 'Incidencia registrada.');
    }

    public function justify(Request $request, int $incident, ReviewIncident $review): RedirectResponse
    {
        $found = AttendanceIncident::query()->visibleTo($request->user())->with('employee')->findOrFail($incident);
        Gate::authorize('reviewIncident', $found->employee);
        $data = $request->validate([
            'justification_type' => ['required', Rule::enum(JustificationType::class)],
            'comment' => ['required', 'string', 'max:500'],
        ]);

        return $this->attempt(fn () => $review->justify($request->user(), $found, JustificationType::from($data['justification_type']), $data['comment']), 'Incidencia justificada.');
    }

    public function reject(Request $request, int $incident, ReviewIncident $review): RedirectResponse
    {
        $found = AttendanceIncident::query()->visibleTo($request->user())->with('employee')->findOrFail($incident);
        Gate::authorize('reviewIncident', $found->employee);
        $data = $request->validate(['comment' => ['required', 'string', 'max:500']]);

        return $this->attempt(fn () => $review->reject($request->user(), $found, $data['comment']), 'Justificación rechazada; la incidencia sigue como injustificada.');
    }
}
