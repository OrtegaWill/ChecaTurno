<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->cascadeOnUpdate()->nullOnDelete();
            $table->string('action', 100);
            $table->string('entity_type', 100)->nullable();
            $table->unsignedBigInteger('entity_id')->nullable();
            $table->string('description', 1000)->nullable();
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->dateTime('created_at')->useCurrent();

            $table->index(['user_id', 'created_at'], 'ix_audit_user_date');
            $table->index(['entity_type', 'entity_id'], 'ix_audit_entity');
            $table->index(['action', 'created_at'], 'ix_audit_action_date');
        });

        Schema::create('security_events', function (Blueprint $table) {
            $table->id();
            // UNAUTHORIZED_DEVICE, NIP_FAILED, NIP_LOCKED, LOGIN_FAILED, ACCESS_DENIED, CLOCK_DRIFT...
            $table->string('event_type', 60);
            $table->unsignedBigInteger('device_id')->nullable();
            $table->unsignedBigInteger('employee_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->string('details', 500)->nullable(); // nunca credenciales ni NIP
            $table->dateTime('created_at')->useCurrent();

            $table->index(['event_type', 'created_at'], 'ix_security_type_date');
            $table->index(['device_id', 'created_at'], 'ix_security_device');
            $table->index(['ip_address', 'created_at'], 'ix_security_ip');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('security_events');
        Schema::dropIfExists('audit_logs');
    }
};
