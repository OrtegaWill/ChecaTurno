<?php

declare(strict_types=1);

namespace App\Actions\Schedules;

use App\Models\WorkSchedule;
use App\Models\WorkScheduleDay;
use App\Support\Audit;
use App\Support\CompanyTime;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** CRUD de horarios (RF-HOR-01..05). */
final class SaveSchedule
{
    /**
     * @param  array{name: string, late_tolerance_minutes: int, is_active?: bool, days: array<int, array{start: string, end: string}>}  $data  días indexados por iso_weekday; un día ausente es descanso
     */
    public function handle(array $data, ?WorkSchedule $schedule = null): WorkSchedule
    {
        return DB::transaction(function () use ($data, $schedule): WorkSchedule {
            $old = null;

            if ($schedule !== null) {
                $schedule = WorkSchedule::query()->lockForUpdate()->findOrFail($schedule->id);
                $old = $this->snapshot($schedule);

                if ($schedule->hasHistory(CompanyTime::now()->toDateString()) && $this->changesRules($schedule, $data)) {
                    throw ValidationException::withMessages([
                        'name' => 'Este horario ya se usó en el pasado; no se puede cambiar su tolerancia ni sus días. Duplícalo y asigna la copia.',
                    ]);
                }
            }

            $schedule ??= new WorkSchedule;
            $schedule->fill([
                'name' => $data['name'],
                'late_tolerance_minutes' => $data['late_tolerance_minutes'],
                'is_active' => $data['is_active'] ?? true,
            ])->save();

            $schedule->days()->delete();
            foreach ($data['days'] as $weekday => $day) {
                $schedule->days()->create(['iso_weekday' => $weekday, 'start_time' => $day['start'], 'end_time' => $day['end']]);
            }

            $schedule->load('days');
            Audit::record($old === null ? 'schedule.created' : 'schedule.updated', $schedule, $old, $this->snapshot($schedule));

            return $schedule;
        });
    }

    public function duplicate(WorkSchedule $schedule): WorkSchedule
    {
        $days = $schedule->days->mapWithKeys(fn (WorkScheduleDay $d) => [$d->iso_weekday => ['start' => $d->startHm(), 'end' => $d->endHm()]])->all();

        $base = $schedule->name.' (copia)';
        $name = $base;
        for ($i = 2; WorkSchedule::where('name', $name)->exists(); $i++) {
            $name = "{$base} {$i}";
        }

        return $this->handle(['name' => $name, 'late_tolerance_minutes' => $schedule->late_tolerance_minutes, 'days' => $days]);
    }

    /** @param  array<string, mixed>  $data */
    private function changesRules(WorkSchedule $schedule, array $data): bool
    {
        $schedule->loadMissing('days');
        $current = $schedule->days->mapWithKeys(fn (WorkScheduleDay $d) => [$d->iso_weekday => ['start' => $d->startHm(), 'end' => $d->endHm()]])->all();
        $incoming = array_map(fn (array $d) => ['start' => substr($d['start'], 0, 5), 'end' => substr($d['end'], 0, 5)], $data['days']);
        ksort($incoming);
        ksort($current);

        return $current !== $incoming || $schedule->late_tolerance_minutes !== (int) $data['late_tolerance_minutes'];
    }

    /** @return array<string, mixed> */
    private function snapshot(WorkSchedule $schedule): array
    {
        return [
            'name' => $schedule->name,
            'late_tolerance_minutes' => $schedule->late_tolerance_minutes,
            'is_active' => $schedule->is_active,
            'days' => $schedule->days->mapWithKeys(fn (WorkScheduleDay $d) => [$d->iso_weekday => $d->startHm().'-'.$d->endHm()])->all(),
        ];
    }
}
