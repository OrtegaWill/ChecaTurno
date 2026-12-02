<?php

declare(strict_types=1);

use App\Support\CompanyTime;
use Carbon\CarbonImmutable;

it('ADR-003 la zona de la aplicación es UTC y la de la empresa se aplica al presentar', function () {
    expect(config('app.timezone'))->toBe('UTC');

    $utc = CarbonImmutable::parse('2026-12-02 03:30:00', 'UTC');

    expect(CompanyTime::format($utc))->toBe('01/12/2026 21:30')
        ->and(CompanyTime::workDate($utc))->toBe('2026-12-01');
});
