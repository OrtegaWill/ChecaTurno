<?php

declare(strict_types=1);

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Employee;
use App\Models\PayrollExport;
use App\Support\Audit;
use App\Support\CompanyTime;
use App\Support\Reports\PayrollExports;
use App\Support\Reports\ReportBuilder;
use App\Support\Reports\ReportCatalog;
use App\Support\Reports\ReportDocument;
use App\Support\Reports\ReportDownload;
use App\Support\Reports\ReportFilters;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Reportes y exportaciones (SPEC-08 §2 y §3). El alcance sale del permiso del usuario (reports.view / payroll.export),
 * nunca de los parámetros: un empleado fuera de alcance responde 404 (CA-REP-02). Toda exportación se audita (RN-REP-04).
 */
final class ReportController extends Controller
{
    public function __construct(private readonly ReportBuilder $builder) {}

    public function index(Request $request): View
    {
        $user = $request->user();

        return view('reports.index', [
            'reports' => array_filter(ReportCatalog::all(), fn (string $key) => $user->can(ReportCatalog::viewPermission($key)), ARRAY_FILTER_USE_KEY),
        ]);
    }

    public function show(Request $request, string $key): View
    {
        $user = $request->user();
        abort_unless($user->can(ReportCatalog::viewPermission($key)), 403);
        $filters = $this->filters($request, $key);
        $table = $this->builder->build($user, $key, $filters);

        $history = $key === ReportCatalog::PAYROLL ? PayrollExports::overlapping($filters->from, $filters->to) : collect();

        return view('reports.show', [
            'key' => $key,
            'table' => $table,
            'filters' => $filters,
            'own' => false,
            'canExport' => $user->can(ReportCatalog::exportPermission($key)),
            'statuses' => ReportCatalog::statuses($key),
            'employees' => Employee::query()->inScopeOf($user, ReportCatalog::viewPermission($key), false)->orderBy('last_name')->orderBy('first_name')->get(),
            'departments' => $user->permissionScope(ReportCatalog::viewPermission($key)) === 'all' ? Department::query()->orderBy('name')->get() : collect(),
            'supervisors' => $user->permissionScope(ReportCatalog::viewPermission($key)) === 'all'
                ? Employee::query()->whereIn('id', Employee::query()->whereNotNull('supervisor_id')->select('supervisor_id'))->orderBy('last_name')->orderBy('first_name')->get() : collect(),
            'exported' => $history->map(fn (PayrollExport $e) => [
                'export' => $e, 'corrections' => PayrollExports::correctionsSince($e),
            ]),
        ]);
    }

    /** SPEC-08 §2 «Mis registros»: la asistencia propia; el filtro de empleado no existe, el empleado sale de la sesión. */
    public function mine(Request $request): View
    {
        $employee = $this->ownEmployee($request);
        $filters = $this->filters($request, 'asistencia', own: true);

        return view('reports.show', [
            'key' => 'mis-registros',
            'table' => $this->builder->own($request->user(), $employee, $filters),
            'filters' => $filters,
            'own' => true,
            'canExport' => false,
            'statuses' => [], 'employees' => collect(), 'departments' => collect(), 'supervisors' => collect(), 'exported' => collect(),
        ]);
    }

    public function export(Request $request, string $key): Response
    {
        $user = $request->user();
        abort_unless($user->can(ReportCatalog::exportPermission($key)), 403);
        $format = (string) $request->validate(['formato' => ['required', Rule::in([ReportDownload::XLSX, ReportDownload::PDF])]])['formato'];
        $filters = $this->filters($request, $key);

        $employees = $this->builder->employees($user, $key, $filters);
        $table = $this->builder->forEmployees($user, $key, $employees, $filters);
        $document = ReportDocument::make($table, $filters, $user);

        // RN-REP-04 / RF-AUD-03: la auditoría y el registro de prenómina se escriben antes de entregar el archivo; si fallan, no hay descarga.
        DB::transaction(function () use ($key, $format, $filters, $employees, $table, $user): void {
            $payroll = null;
            if ($key === ReportCatalog::PAYROLL) {
                $payroll = PayrollExport::create([
                    'user_id' => $user->id, 'format' => strtoupper($format),
                    'period_start' => $filters->from, 'period_end' => $filters->to,
                    'employee_ids' => $employees->pluck('id')->values()->all(), 'filters' => $filters->toQuery(),
                    'open_incidents' => $this->builder->openIncidents($employees, $filters), 'exported_at' => now(),
                ]);
            }
            Audit::record(
                $key === ReportCatalog::PAYROLL ? 'payroll.exported' : 'report.exported',
                $payroll, null,
                ['report' => $key, 'format' => $format, 'filters' => $filters->toQuery(), 'employees' => $employees->count(), 'rows' => count($table->rows)],
                'Exportación de '.ReportCatalog::label($key).' ('.$filters->periodLabel().', '.strtoupper($format).', '.$employees->count().' empleados)',
            );
        });

        return app(ReportDownload::class)->respond($document, $filters, $format);
    }

    private function filters(Request $request, string $key, bool $own = false): ReportFilters
    {
        $today = CompanyTime::now()->toDateString();
        $data = $request->validate([
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:desde'],
            'empleado' => $own ? ['prohibited'] : ['nullable', 'integer'],
            'departamento' => $own ? ['prohibited'] : ['nullable', 'integer'],
            'supervisor' => $own ? ['prohibited'] : ['nullable', 'integer'],
            'estatus' => ['nullable', Rule::in(array_keys(ReportCatalog::statuses($key)))],
        ]);
        $filters = ReportFilters::fromInput($data, $today);

        if (CarbonImmutable::parse($filters->from)->diffInDays(CarbonImmutable::parse($filters->to)) >= ReportFilters::MAX_DAYS) {
            throw ValidationException::withMessages(['hasta' => 'El periodo no puede pasar de '.ReportFilters::MAX_DAYS.' días; divídelo en varios.']);
        }

        return $filters;
    }
}
