<?php

declare(strict_types=1);

namespace App\Http\Controllers\Employee;

use App\Actions\Requests\RequestPermission;
use App\Actions\Requests\ReviewPermission;
use App\Enums\PermissionType;
use App\Http\Controllers\Controller;
use App\Models\PermissionRequest;
use App\Support\CompanyTime;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Mis permisos: solicitudes propias por horas o días (SPEC-07 §2). */
final class PermissionController extends Controller
{
    public function index(Request $request): View
    {
        $employee = $this->ownEmployee($request);

        return view('me.permissions', [
            'requests' => PermissionRequest::query()->where('employee_id', $employee->id)->latest('id')->limit(30)->get(),
            'types' => PermissionType::cases(),
            'today' => CompanyTime::now()->toDateString(),
        ]);
    }

    public function store(Request $request, RequestPermission $action): RedirectResponse
    {
        $employee = $this->ownEmployee($request);
        $data = $request->validate([
            'permission_type' => ['required', Rule::enum(PermissionType::class)],
            'start_at' => ['required', 'date_format:Y-m-d\TH:i'],
            'end_at' => ['required', 'date_format:Y-m-d\TH:i'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        return $this->attempt(fn () => $action->handle(
            $request->user(), $employee, PermissionType::from($data['permission_type']),
            str_replace('T', ' ', $data['start_at']), str_replace('T', ' ', $data['end_at']), $data['reason'],
        ), 'Solicitud enviada. Tu supervisor la revisará.');
    }

    public function cancel(Request $request, int $permission, ReviewPermission $review): RedirectResponse
    {
        $employee = $this->ownEmployee($request);
        $found = PermissionRequest::query()->where('employee_id', $employee->id)->findOrFail($permission);

        return $this->attempt(fn () => $review->cancel($request->user(), $found), 'Solicitud cancelada.');
    }
}
