<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Requests\ReviewPermission;
use App\Actions\Requests\ReviewVacation;
use App\Enums\RequestStatus;
use App\Models\Employee;
use App\Models\PermissionRequest;
use App\Models\VacationRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Bandeja de solicitudes de vacaciones y permisos para quien autoriza (RF-VAC-04, RF-PER-03). Un supervisor solo ve
 * y resuelve las de su equipo, nunca las propias (RN-ROL-02); las del supervisor las resuelve el administrador.
 */
final class RequestReviewController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $ids = Employee::query()->inScopeOf($user, 'requests.review', false)->select('id');

        return view('requests.index', [
            'pendingVacations' => VacationRequest::query()->with('employee')->whereIn('employee_id', $ids)->where('status', RequestStatus::Pending->value)->orderBy('start_date')->get(),
            'pendingPermissions' => PermissionRequest::query()->with('employee')->whereIn('employee_id', $ids)->where('status', RequestStatus::Pending->value)->orderBy('start_at')->get(),
            'upcomingVacations' => VacationRequest::query()->with('employee')->whereIn('employee_id', $ids)->where('status', RequestStatus::Approved->value)
                ->whereDate('start_date', '>', now()->toDateString())->orderBy('start_date')->get(),
            'recentVacations' => VacationRequest::query()->with(['employee', 'reviewer'])->whereIn('employee_id', $ids)->where('status', '!=', RequestStatus::Pending->value)->latest('reviewed_at')->limit(15)->get(),
            'recentPermissions' => PermissionRequest::query()->with(['employee', 'reviewer'])->whereIn('employee_id', $ids)->where('status', '!=', RequestStatus::Pending->value)->latest('reviewed_at')->limit(15)->get(),
        ]);
    }

    public function approveVacation(Request $request, int $vacation, ReviewVacation $review): RedirectResponse
    {
        $found = $this->vacation($request, $vacation);
        $data = $request->validate(['comment' => ['nullable', 'string', 'max:500']]);

        return $this->attempt(fn () => $review->approve($request->user(), $found, $data['comment'] ?? null), 'Vacaciones aprobadas.');
    }

    public function rejectVacation(Request $request, int $vacation, ReviewVacation $review): RedirectResponse
    {
        $found = $this->vacation($request, $vacation);
        $data = $request->validate(['comment' => ['required', 'string', 'max:500']]);

        return $this->attempt(fn () => $review->reject($request->user(), $found, $data['comment']), 'Vacaciones rechazadas.');
    }

    public function cancelVacation(Request $request, int $vacation, ReviewVacation $review): RedirectResponse
    {
        $found = $this->vacation($request, $vacation);

        return $this->attempt(fn () => $review->cancel($request->user(), $found, false), 'Vacaciones canceladas.');
    }

    public function approvePermission(Request $request, int $permission, ReviewPermission $review): RedirectResponse
    {
        $found = $this->permission($request, $permission);
        $data = $request->validate(['comment' => ['nullable', 'string', 'max:500']]);

        return $this->attempt(fn () => $review->approve($request->user(), $found, $data['comment'] ?? null), 'Permiso aprobado.');
    }

    public function rejectPermission(Request $request, int $permission, ReviewPermission $review): RedirectResponse
    {
        $found = $this->permission($request, $permission);
        $data = $request->validate(['comment' => ['required', 'string', 'max:500']]);

        return $this->attempt(fn () => $review->reject($request->user(), $found, $data['comment']), 'Permiso rechazado.');
    }

    private function vacation(Request $request, int $id): VacationRequest
    {
        $found = VacationRequest::query()->with('employee')->findOrFail($id);
        Gate::authorize('review', $found->employee);

        return $found;
    }

    private function permission(Request $request, int $id): PermissionRequest
    {
        $found = PermissionRequest::query()->with('employee')->findOrFail($id);
        Gate::authorize('review', $found->employee);

        return $found;
    }
}
