<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['schedule_id', 'iso_weekday', 'start_time', 'end_time'])]
class WorkScheduleDay extends Model
{
    public const WEEKDAYS = [1 => 'Lunes', 2 => 'Martes', 3 => 'Miércoles', 4 => 'Jueves', 5 => 'Viernes', 6 => 'Sábado', 7 => 'Domingo'];

    public function startHm(): string
    {
        return substr((string) $this->start_time, 0, 5);
    }

    public function endHm(): string
    {
        return substr((string) $this->end_time, 0, 5);
    }

    /** RF-HOR-02: salida menor que entrada = termina al día siguiente. */
    public function endsNextDay(): bool
    {
        return $this->endHm() < $this->startHm();
    }

    public function durationMinutes(): int
    {
        return self::minutesBetween($this->startHm(), $this->endHm());
    }

    public static function minutesBetween(string $start, string $end): int
    {
        $s = ((int) substr($start, 0, 2)) * 60 + (int) substr($start, 3, 2);
        $e = ((int) substr($end, 0, 2)) * 60 + (int) substr($end, 3, 2);

        return $e >= $s ? $e - $s : $e + 1440 - $s;
    }

    public function weekdayLabel(): string
    {
        return self::WEEKDAYS[$this->iso_weekday];
    }
}
