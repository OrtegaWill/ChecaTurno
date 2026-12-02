<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SPEC-05 / SPEC-06 · checadas inmutables, catálogo de incidencias, incidencias y marca de día evaluado.
 * Además agrega a `authorized_devices` los campos de la marca de cambio anómalo de IP (SPEC-04 §5.2).
 * Los campos `vacation_request_id` y `permission_request_id` quedan sin llave foránea: sus tablas llegan en la Fase 6.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreignId('device_id')->nullable()->constrained('authorized_devices')->cascadeOnUpdate()->restrictOnDelete(); // nulo si source = ADMIN_CORRECTION
            $table->string('event_type', 12); // ENTRY, MEAL_START, MEAL_END, EXIT
            $table->dateTime('recorded_at'); // UTC generado por el servidor
            $table->date('local_work_date'); // fecha laboral (día de la entrada) en la zona de la empresa
            $table->unsignedSmallInteger('sequence_no'); // consecutivo por empleado y fecha laboral
            $table->string('timezone', 64)->default('America/Mexico_City');
            $table->string('source', 20)->default('KIOSK'); // KIOSK, ADMIN_CORRECTION
            $table->char('client_request_id', 36)->nullable(); // evita doble envío del formulario
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->timestamp('created_at')->nullable()->useCurrent();

            $table->unique(['employee_id', 'local_work_date', 'sequence_no'], 'uk_attendance_sequence');
            $table->unique(['employee_id', 'client_request_id'], 'uk_attendance_request');
            $table->index(['local_work_date', 'event_type'], 'ix_attendance_date_event');
            $table->index(['device_id', 'recorded_at'], 'ix_attendance_device_date');
            $table->index(['employee_id', 'id'], 'ix_attendance_employee_last');
        });

        Schema::create('incident_types', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique('uk_incident_types_code');
            $table->string('name', 100)->unique('uk_incident_types_name');
            $table->string('description', 255)->nullable();
            $table->boolean('is_system_generated')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('attendance_incidents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreignId('incident_type_id')->constrained('incident_types')->cascadeOnUpdate()->restrictOnDelete();
            $table->date('incident_date');
            $table->string('source', 10)->default('SYSTEM'); // SYSTEM, MANUAL
            $table->string('auto_key', 80)->nullable(); // idempotencia: '' o id de la checada en SYSTEM; nulo en MANUAL
            $table->foreignId('attendance_record_id')->nullable()->constrained('attendance_records')->cascadeOnUpdate()->nullOnDelete();
            $table->unsignedBigInteger('vacation_request_id')->nullable(); // FK en la Fase 6
            $table->unsignedBigInteger('permission_request_id')->nullable(); // FK en la Fase 6
            $table->string('description', 1000);
            $table->string('status', 10)->default('OPEN'); // OPEN, JUSTIFIED, REJECTED, CLOSED
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->cascadeOnUpdate()->nullOnDelete();
            $table->foreignId('reviewed_by_user_id')->nullable()->constrained('users')->cascadeOnUpdate()->nullOnDelete();
            $table->dateTime('reviewed_at')->nullable();
            $table->string('review_comment', 500)->nullable();
            $table->timestamps();

            $table->unique(['employee_id', 'incident_date', 'incident_type_id', 'auto_key'], 'uk_incident_auto');
            $table->index(['employee_id', 'incident_date'], 'ix_incidents_employee_date');
            $table->index(['status', 'incident_date'], 'ix_incidents_status_date');
        });

        // Marca de "día ya evaluado" para que el cierre no recorra siempre los mismos días (RF-ASI-01, RF-ASI-05).
        Schema::create('attendance_day_evaluations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnUpdate()->restrictOnDelete();
            $table->date('work_date');
            $table->dateTime('evaluated_at');

            $table->unique(['employee_id', 'work_date'], 'uk_day_evaluation');
        });

        Schema::table('authorized_devices', function (Blueprint $table) {
            $table->string('usual_network', 64)->nullable()->after('last_ip'); // red habitual: /24 IPv4 o /48 IPv6
            $table->dateTime('ip_anomaly_at')->nullable()->after('usual_network');
            $table->string('ip_anomaly_ip', 45)->nullable()->after('ip_anomaly_at'); // IP desde la que se detectó el cambio
        });
    }

    public function down(): void
    {
        Schema::table('authorized_devices', function (Blueprint $table) {
            $table->dropColumn(['usual_network', 'ip_anomaly_at', 'ip_anomaly_ip']);
        });
        Schema::dropIfExists('attendance_day_evaluations');
        Schema::dropIfExists('attendance_incidents');
        Schema::dropIfExists('incident_types');
        Schema::dropIfExists('attendance_records');
    }
};
