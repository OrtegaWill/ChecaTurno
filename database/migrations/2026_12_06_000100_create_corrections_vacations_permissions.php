<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * SPEC-06 §7 y SPEC-07 · correcciones de checadas, saldos y solicitudes de vacaciones, permisos, y las
 * llaves foráneas que la Fase 5 dejó pendientes en `attendance_incidents`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_corrections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnUpdate()->restrictOnDelete();
            $table->date('work_date'); // fecha laboral que se corrige
            $table->foreignId('attendance_record_id')->nullable()->constrained('attendance_records')->cascadeOnUpdate()->restrictOnDelete(); // nulo en MANUAL_ENTRY
            $table->foreignId('resulting_record_id')->nullable()->constrained('attendance_records')->cascadeOnUpdate()->restrictOnDelete();
            $table->string('correction_type', 15); // VOID, REPLACEMENT, MANUAL_ENTRY, ANNOTATION
            $table->string('proposed_event_type', 12)->nullable(); // REPLACEMENT y MANUAL_ENTRY
            $table->dateTime('proposed_recorded_at')->nullable(); // UTC, solo REPLACEMENT y MANUAL_ENTRY
            $table->string('reason', 500);
            $table->string('status', 10)->default('PENDING'); // PENDING, APPROVED, REJECTED
            $table->foreignId('created_by_user_id')->constrained('users')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreignId('approved_by_user_id')->nullable()->constrained('users')->cascadeOnUpdate()->nullOnDelete();
            $table->dateTime('approved_at')->nullable();
            $table->string('review_comment', 500)->nullable();
            $table->timestamps();

            $table->index(['employee_id', 'work_date'], 'ix_corrections_employee_date');
            $table->index(['attendance_record_id', 'status'], 'ix_corrections_record');
            $table->index('status', 'ix_corrections_status');
        });

        Schema::create('vacation_balances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnUpdate()->restrictOnDelete();
            $table->unsignedSmallInteger('period_year');
            $table->decimal('days_available', 6, 2)->default(0);
            $table->foreignId('updated_by_user_id')->nullable()->constrained('users')->cascadeOnUpdate()->nullOnDelete();
            $table->timestamps();

            $table->unique(['employee_id', 'period_year'], 'uk_balance_employee_year');
        });

        // RN-VAC-02: el saldo nunca es negativo. SQLite (pruebas) no admite agregar un CHECK a una tabla existente.
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE vacation_balances ADD CONSTRAINT chk_balance_nonnegative CHECK (days_available >= 0)');
        }

        Schema::create('vacation_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnUpdate()->restrictOnDelete();
            $table->date('start_date');
            $table->date('end_date');
            $table->decimal('requested_days', 6, 2); // calculado por el sistema
            $table->string('reason', 500)->nullable();
            $table->string('status', 10)->default('PENDING'); // PENDING, APPROVED, REJECTED, CANCELLED
            $table->dateTime('requested_at');
            $table->foreignId('reviewed_by_user_id')->nullable()->constrained('users')->cascadeOnUpdate()->nullOnDelete();
            $table->dateTime('reviewed_at')->nullable();
            $table->string('review_comment', 500)->nullable();
            $table->timestamps();

            $table->index(['employee_id', 'status'], 'ix_vac_requests_employee_status');
            $table->index(['start_date', 'end_date'], 'ix_vac_requests_dates');
        });

        Schema::create('vacation_balance_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreignId('vacation_balance_id')->constrained('vacation_balances')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreignId('vacation_request_id')->nullable()->constrained('vacation_requests')->cascadeOnUpdate()->restrictOnDelete();
            $table->string('movement_type', 15); // ADMIN_CREDIT, ADMIN_DEBIT, VACATION_USE, REVERSAL
            $table->decimal('days_delta', 6, 2); // positivo suma; negativo resta
            $table->string('description', 500);
            $table->foreignId('created_by_user_id')->constrained('users')->cascadeOnUpdate()->restrictOnDelete();
            $table->timestamp('created_at')->useCurrent();

            // RF-VAC-05: un solo VACATION_USE (y un solo REVERSAL) por solicitud; aprobar dos veces no descuenta dos veces.
            $table->unique(['vacation_request_id', 'movement_type'], 'uk_movement_request_type');
            $table->index(['employee_id', 'created_at'], 'ix_movements_employee_date');
        });

        Schema::create('permission_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnUpdate()->restrictOnDelete();
            $table->string('permission_type', 10)->default('PERSONAL'); // PERSONAL, MEDICAL, UNPAID, OTHER
            $table->dateTime('start_at'); // UTC
            $table->dateTime('end_at'); // UTC
            $table->string('reason', 500);
            $table->string('status', 10)->default('PENDING'); // PENDING, APPROVED, REJECTED, CANCELLED
            $table->dateTime('requested_at');
            $table->foreignId('reviewed_by_user_id')->nullable()->constrained('users')->cascadeOnUpdate()->nullOnDelete();
            $table->dateTime('reviewed_at')->nullable();
            $table->string('review_comment', 500)->nullable();
            $table->timestamps();

            $table->index(['employee_id', 'status'], 'ix_perm_requests_employee_status');
            $table->index(['start_at', 'end_at'], 'ix_perm_requests_dates');
        });

        Schema::table('attendance_incidents', function (Blueprint $table) {
            $table->string('justification_type', 15)->nullable()->after('status'); // VACATION, PERMISSION, MEDICAL_LEAVE, OTHER
            $table->foreign('vacation_request_id', 'fk_incident_vacation')->references('id')->on('vacation_requests')->cascadeOnUpdate()->nullOnDelete();
            $table->foreign('permission_request_id', 'fk_incident_permission')->references('id')->on('permission_requests')->cascadeOnUpdate()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('attendance_incidents', function (Blueprint $table) {
            $table->dropForeign('fk_incident_vacation');
            $table->dropForeign('fk_incident_permission');
            $table->dropColumn('justification_type');
        });
        Schema::dropIfExists('permission_requests');
        Schema::dropIfExists('vacation_balance_movements');
        Schema::dropIfExists('vacation_requests');
        Schema::dropIfExists('vacation_balances');
        Schema::dropIfExists('attendance_corrections');
    }
};
