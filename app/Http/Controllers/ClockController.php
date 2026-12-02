<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\View\View;

/**
 * Encabezado del reloj checador (RF-CFG-01, CA-CFG-01). El nombre y la ubicación salen siempre de la
 * configuración. La pantalla de checada (Fase 5) reutiliza `branding()` y consulta /reloj/encabezado
 * cada pocos minutos para resincronizar sin recargar.
 */
final class ClockController extends Controller
{
    /** @return array{system: string, company: string, location: string} */
    public static function branding(): array
    {
        return [
            'system' => 'ChecaTurno', // marca fija (RF-CFG-04)
            'company' => (string) Settings::get('company_name', 'Bella Qeen'),
            'location' => (string) Settings::get('company_location', 'México'),
        ];
    }

    public function show(): View
    {
        return view('clock.show', ['branding' => self::branding()]);
    }

    public function header(): JsonResponse
    {
        return response()->json(self::branding())->header('Cache-Control', 'no-store');
    }
}
