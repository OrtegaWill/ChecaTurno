<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** SPEC-04 · modelo-datos-revisado: varias computadoras autorizadas y códigos de activación de un solo uso. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('authorized_devices', function (Blueprint $table) {
            $table->id();
            $table->uuid('device_uuid')->unique('uk_devices_uuid'); // identificador interno: no es credencial
            $table->string('name', 100);
            $table->char('token_hash', 64)->nullable()->unique('uk_devices_token_hash'); // SHA-256 del token de la cookie
            $table->string('status', 20)->default('PENDING'); // PENDING, ACTIVE, DISABLED, REVOKED
            $table->dateTime('activated_at')->nullable();
            $table->dateTime('last_used_at')->nullable();
            $table->string('last_ip', 45)->nullable();
            $table->string('user_agent_summary', 255)->nullable();
            $table->dateTime('disabled_at')->nullable();
            $table->foreignId('disabled_by_user_id')->nullable()->constrained('users')->cascadeOnUpdate()->nullOnDelete();
            $table->dateTime('revoked_at')->nullable();
            $table->foreignId('revoked_by_user_id')->nullable()->constrained('users')->cascadeOnUpdate()->nullOnDelete();
            $table->string('revocation_reason', 255)->nullable();
            $table->foreignId('created_by_user_id')->constrained('users')->cascadeOnUpdate()->restrictOnDelete();
            $table->timestamps();

            $table->index('status', 'ix_devices_status');
        });

        Schema::create('device_activation_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('device_id')->constrained('authorized_devices')->cascadeOnUpdate()->cascadeOnDelete();
            $table->char('code_hash', 64)->unique('uk_activation_code_hash'); // el código se muestra una sola vez
            $table->string('purpose', 20)->default('ACTIVATION'); // ACTIVATION, REAUTHORIZATION
            $table->dateTime('expires_at');
            $table->dateTime('used_at')->nullable();
            $table->foreignId('created_by_user_id')->constrained('users')->cascadeOnUpdate()->restrictOnDelete();
            $table->dateTime('created_at')->useCurrent();

            $table->index(['device_id', 'expires_at'], 'ix_activation_device');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('device_activation_codes');
        Schema::dropIfExists('authorized_devices');
    }
};
