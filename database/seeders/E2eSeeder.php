<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Employee;
use App\Models\EmployeeScheduleAssignment;
use App\Models\User;
use App\Models\VacationBalance;
use App\Models\VacationBalanceMovement;
use App\Models\WorkSchedule;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

/**
 * Datos conocidos para las pruebas de extremo a extremo con Playwright (`npm run e2e`).
 * Solo corre con APP_ENV=e2e: jamás debe sembrar credenciales conocidas en un ambiente real (RF-AUT-04).
 * Las credenciales de este archivo son de prueba y no se usan fuera de la base desechable del E2E.
 */
class E2eSeeder extends Seeder
{
    public const PASSWORD = 'Clave-E2E-2026!';

    public const NIP = '482916';

    public function run(): void
    {
        if (! app()->environment('e2e')) {
            throw new RuntimeException('E2eSeeder solo puede ejecutarse con APP_ENV=e2e.');
        }

        $this->call([RoleSeeder::class, SystemSettingSeeder::class, DepartmentSeeder::class, IncidentTypeSeeder::class]);

        User::factory()->admin()->create(['name' => 'Ana Administradora', 'email' => 'admin@e2e.test', 'password' => self::PASSWORD]);

        $boss = Employee::factory()->create(['employee_code' => 'S01', 'first_name' => 'Sergio', 'last_name' => 'Supervisor', 'second_last_name' => 'Prueba']);
        User::factory()->supervisor()->create(['name' => 'Sergio Supervisor', 'email' => 'supervisor@e2e.test', 'password' => self::PASSWORD, 'employee_id' => $boss->id]);

        $worker = Employee::factory()->create([
            'employee_code' => 'E100', 'first_name' => 'Elena', 'last_name' => 'Empleada', 'second_last_name' => 'Prueba',
            'supervisor_id' => $boss->id, 'nip_hash' => Hash::make(self::NIP), 'nip_must_change' => false,
        ]);
        User::factory()->employee()->create(['name' => 'Elena Empleada', 'email' => 'empleado@e2e.test', 'password' => self::PASSWORD, 'employee_id' => $worker->id]);

        $schedule = WorkSchedule::create(['name' => 'Oficina E2E', 'late_tolerance_minutes' => 10]);
        foreach ([1, 2, 3, 4, 5] as $weekday) {
            $schedule->days()->create(['iso_weekday' => $weekday, 'start_time' => '09:00', 'end_time' => '18:00']);
        }
        foreach ([$boss, $worker] as $employee) {
            EmployeeScheduleAssignment::create(['employee_id' => $employee->id, 'schedule_id' => $schedule->id, 'effective_from' => '2026-01-01']);
        }

        $balance = VacationBalance::create(['employee_id' => $worker->id, 'period_year' => (int) now()->year, 'days_available' => 12]);
        VacationBalanceMovement::create([
            'employee_id' => $worker->id, 'vacation_balance_id' => $balance->id, 'movement_type' => 'ADMIN_CREDIT',
            'days_delta' => 12, 'description' => 'Saldo inicial E2E', 'created_by_user_id' => User::where('email', 'admin@e2e.test')->value('id'),
        ]);
    }
}
