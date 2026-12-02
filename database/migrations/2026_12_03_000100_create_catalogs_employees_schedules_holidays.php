<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** SPEC-03: departamentos, puestos, empleados, horarios, asignaciones y festivos. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('departments', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique('uk_departments_name');
            $table->string('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('positions', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique('uk_positions_name');
            $table->string('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->string('employee_code', 30)->unique('uk_employees_code'); // inmutable si hay checadas
            $table->string('first_name', 100);
            $table->string('last_name', 100);
            $table->string('second_last_name', 100)->nullable();
            $table->string('contact_email', 150)->nullable();
            $table->string('phone', 30)->nullable();
            $table->foreignId('department_id')->nullable()->constrained('departments')->cascadeOnUpdate()->nullOnDelete();
            $table->foreignId('position_id')->nullable()->constrained('positions')->cascadeOnUpdate()->nullOnDelete();
            $table->foreignId('supervisor_id')->nullable()->constrained('employees')->cascadeOnUpdate()->nullOnDelete();
            $table->date('hire_date');
            $table->date('termination_date')->nullable();
            $table->string('status', 12)->default('ACTIVE'); // ACTIVE | INACTIVE | TERMINATED
            $table->string('nip_hash'); // nunca texto plano
            $table->dateTime('nip_changed_at')->nullable();
            $table->boolean('nip_must_change')->default(true);
            $table->unsignedTinyInteger('failed_nip_attempts')->default(0);
            $table->dateTime('nip_locked_until')->nullable(); // UTC
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['status', 'last_name', 'first_name'], 'ix_employees_status_name');
            $table->index('department_id', 'ix_employees_department');
            $table->index('position_id', 'ix_employees_position');
            $table->index('supervisor_id', 'ix_employees_supervisor');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreign('employee_id', 'fk_users_employee')->references('id')->on('employees')->cascadeOnUpdate()->nullOnDelete();
        });

        Schema::create('work_schedules', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique('uk_work_schedules_name');
            $table->unsignedSmallInteger('late_tolerance_minutes')->default(10);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('work_schedule_days', function (Blueprint $table) {
            $table->id();
            $table->foreignId('schedule_id')->constrained('work_schedules')->cascadeOnUpdate()->cascadeOnDelete();
            $table->unsignedTinyInteger('iso_weekday'); // 1 lunes ... 7 domingo
            $table->time('start_time'); // hora local
            $table->time('end_time'); // menor que start_time = termina al día siguiente
            $table->timestamps();

            $table->unique(['schedule_id', 'iso_weekday'], 'uk_schedule_day');
        });

        Schema::create('employee_schedule_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreignId('schedule_id')->constrained('work_schedules')->cascadeOnUpdate()->restrictOnDelete();
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->foreignId('assigned_by_user_id')->nullable()->constrained('users')->cascadeOnUpdate()->nullOnDelete();
            $table->timestamps();

            $table->index(['employee_id', 'effective_from', 'effective_to'], 'ix_assignment_employee_dates');
        });

        Schema::create('holidays', function (Blueprint $table) {
            $table->id();
            $table->date('holiday_date')->unique('uk_holidays_date');
            $table->string('name', 150);
            $table->boolean('is_paid')->default(true);
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->cascadeOnUpdate()->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('holidays');
        Schema::dropIfExists('employee_schedule_assignments');
        Schema::dropIfExists('work_schedule_days');
        Schema::dropIfExists('work_schedules');
        Schema::table('users', fn (Blueprint $table) => $table->dropForeign('fk_users_employee'));
        Schema::dropIfExists('employees');
        Schema::dropIfExists('positions');
        Schema::dropIfExists('departments');
    }
};
