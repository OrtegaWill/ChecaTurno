<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Attendance\RecordPunch;
use App\Enums\PunchEvent;
use App\Exceptions\PunchRejected;
use App\Http\Middleware\EnsureAuthorizedDevice;
use App\Http\Requests\PunchRequest;
use App\Models\AuthorizedDevice;
use App\Support\CompanyTime;
use App\Support\Nip;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/**
 * Reloj checador (SPEC-05). El encabezado sale siempre de la configuración (RF-CFG-01); la hora, del servidor
 * (RF-CHK-02); y las checadas se registran con `RecordPunch`, que nunca recibe una hora del navegador.
 */
final class ClockController extends Controller
{
    /** @return array{system: string, company: string, location: string} */
    public static function branding(): array
    {
        return [
            'system' => 'ChecaTurno', // marca fija (RF-CFG-04)
            'company' => (string) Settings::get('company_name', 'Bella Qeen'),
            'location' => (string) Settings::get('company_location', 'México'),
        ];
    }

    public function show(): Response
    {
        return response()->view('clock.show', [
            'branding' => self::branding(),
            'mealEnabled' => (bool) Settings::get('meal_break_enabled', false),
            'nipLength' => Nip::length(),
        ])->header('Cache-Control', 'no-store, private');
    }

    /** RF-CHK-02: instante UTC del servidor y datos de zona; el navegador avanza el reloj con su contador monotónico. */
    public function time(): JsonResponse
    {
        $now = CarbonImmutable::now();
        $local = CompanyTime::toLocal($now);

        return response()->json([
            'utc' => $now->format('Y-m-d\TH:i:s.v\Z'),
            'timezone' => CompanyTime::timezone(),
            'iso_week' => (int) $local->isoWeek(),
        ])->header('Cache-Control', 'no-store');
    }

    /** RF-CHK-04: la hora nunca viene del navegador. */
    public function punch(PunchRequest $request, RecordPunch $recordPunch): JsonResponse
    {
        /** @var AuthorizedDevice $device */
        $device = $request->attributes->get(EnsureAuthorizedDevice::ATTRIBUTE);
        $data = $request->validated();

        if (isset($data['new_nip']) && ($data['new_nip_confirmation'] ?? null) !== $data['new_nip']) {
            return $this->error('La confirmación del NIP nuevo no coincide.', 'nip_invalid');
        }

        try {
            $result = $recordPunch->handle(
                $device, $request, $data['employee_code'], $data['nip'], PunchEvent::from($data['event']),
                $data['request_id'], $data['new_nip'] ?? null,
            );
        } catch (PunchRejected $e) {
            return $this->error($e->getMessage(), $e->reason, $e->status);
        }

        $record = $result->record;
        $time = CompanyTime::toLocal($record->recorded_at)->format('H:i');
        $message = "{$result->firstName} · {$record->event_type->registeredLabel()} {$time}".($result->lateMinutes !== null ? ' (retardo)' : '');

        return response()->json([
            'status' => 'ok', 'message' => $message, 'event' => $record->event_type->value, 'late' => $result->lateMinutes !== null,
        ])->header('Cache-Control', 'no-store');
    }

    private function error(string $message, string $reason, int $status = 422): JsonResponse
    {
        return response()->json(['status' => 'error', 'reason' => $reason, 'message' => $message], $status)->header('Cache-Control', 'no-store');
    }

    public function header(): JsonResponse
    {
        return response()->json(self::branding())->header('Cache-Control', 'no-store');
    }
}
