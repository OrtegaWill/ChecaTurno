<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Actions\Devices\ChangeDeviceStatus;
use App\Actions\Devices\CreateDevice;
use App\Actions\Devices\IssueActivationCode;
use App\Actions\Devices\ReviewDevices;
use App\Enums\DeviceStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\DeviceRequest;
use App\Models\AttendanceRecord;
use App\Models\AuditLog;
use App\Models\AuthorizedDevice;
use App\Models\SecurityEvent;
use App\Support\CompanyTime;
use App\Support\DeviceCredential;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Administración de computadoras autorizadas (SPEC-04, permiso devices.manage). Nunca se muestra
 * UUID, token ni hash; el código de activación se entrega una sola vez, en la sesión (flash).
 */
final class DeviceController extends Controller
{
    public function index(Request $request): View
    {
        $status = DeviceStatus::tryFrom((string) $request->query('status'));

        return view('admin.devices.index', [
            'devices' => AuthorizedDevice::query()
                ->with('createdBy:id,name')
                ->when($status, fn ($q) => $q->where('status', $status->value))
                ->orderBy('name')->get(),
            'status' => $status,
            'statuses' => DeviceStatus::cases(),
        ]);
    }

    public function show(AuthorizedDevice $device): View
    {
        $audit = AuditLog::query()->with('user:id,name')
            ->where('entity_type', 'AuthorizedDevice')->where('entity_id', $device->id)
            ->latest('id')->limit(50)->get();
        $rejected = SecurityEvent::query()->where('device_id', $device->id)->latest('id')->limit(20)->get();

        return view('admin.devices.show', ['device' => $device->load('createdBy:id,name'), 'audit' => $audit, 'rejected' => $rejected, 'punchCount' => AttendanceRecord::where('device_id', $device->id)->count()]);
    }

    public function store(DeviceRequest $request, CreateDevice $create): RedirectResponse
    {
        $result = $create->handle($request->validated()['name']);

        return $this->withCode(redirect()->route('admin.devices.index'), $result['device'], $result['code'], $result['expires_at']);
    }

    /** Código nuevo para un equipo pendiente, o reautorización de uno revocado. */
    public function newCode(AuthorizedDevice $device, IssueActivationCode $issue): RedirectResponse
    {
        $result = $issue->handle($device);

        return $this->withCode(redirect()->route('admin.devices.index'), $device, $result['code'], $result['expires_at']);
    }

    /** Revisión mensual realizada (SPEC-04 §5.5). */
    public function review(ReviewDevices $review, Request $request): RedirectResponse
    {
        $review->markReviewed($request->user()?->id);

        return back()->with('status', 'Revisión de equipos registrada.');
    }

    /** Confirma la red nueva de un equipo marcado por cambio anómalo de IP (SPEC-04 §5.2). */
    public function confirmNetwork(AuthorizedDevice $device, ReviewDevices $review): RedirectResponse
    {
        $review->confirmNetwork($device);

        return back()->with('status', "«{$device->name}»: la red nueva queda como habitual.");
    }

    public function disable(AuthorizedDevice $device, ChangeDeviceStatus $change): RedirectResponse
    {
        $change->disable($device);

        return back()->with('status', "«{$device->name}» desactivada. Conserva su credencial y puede reactivarse.");
    }

    public function enable(AuthorizedDevice $device, ChangeDeviceStatus $change): RedirectResponse
    {
        $change->enable($device);

        return back()->with('status', "«{$device->name}» reactivada.");
    }

    public function revoke(Request $request, AuthorizedDevice $device, ChangeDeviceStatus $change): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']], ['reason.required' => 'Escribe el motivo de la revocación.']);
        $change->revoke($device, $data['reason']);

        return back()->with('status', "«{$device->name}» revocada. Ya no puede checar; para volver a usarla hay que reautorizarla.");
    }

    private function withCode(RedirectResponse $redirect, AuthorizedDevice $device, string $code, Carbon $expires): RedirectResponse
    {
        return $redirect->with('activation', [
            'name' => $device->name,
            'code' => DeviceCredential::formatCode($code),
            'expires_at' => $expires->toIso8601String(),
            'expires_local' => CompanyTime::format($expires),
        ]);
    }
}
