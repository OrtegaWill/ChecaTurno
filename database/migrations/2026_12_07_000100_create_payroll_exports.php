<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SPEC-08 §3 / RN-COR-06 (D-11) · registro de exportaciones de prenómina. Solo guarda qué periodo y qué empleados
 * se exportaron y quién lo hizo, nunca el contenido del archivo (LFPDPPP, RF-EXP-04).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payroll_exports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnUpdate()->restrictOnDelete();
            $table->string('format', 5); // XLSX, PDF
            $table->date('period_start'); // fechas locales de la empresa
            $table->date('period_end');
            $table->json('employee_ids'); // empleados incluidos al exportar
            $table->json('filters')->nullable();
            $table->unsignedInteger('open_incidents')->default(0); // incidencias sin revisar al exportar (RN-REP-06)
            $table->dateTime('exported_at'); // UTC

            $table->index(['period_start', 'period_end'], 'ix_payroll_exports_period');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_exports');
    }
};
