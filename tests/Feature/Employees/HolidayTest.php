<?php

declare(strict_types=1);

use App\Models\Holiday;
use App\Models\User;
use App\Support\MandatoryHolidays;

it('RF-FES-02 calcula los festivos obligatorios de 2026 y 2027', function () {
    expect(array_keys(MandatoryHolidays::forYear(2026)))->toBe([
        '2026-01-01', '2026-02-02', '2026-03-16', '2026-05-01', '2026-09-16', '2026-11-16', '2026-12-25',
    ])->and(array_keys(MandatoryHolidays::forYear(2027)))->toBe([
        '2027-01-01', '2027-02-01', '2027-03-15', '2027-05-01', '2027-09-16', '2027-11-15', '2027-12-25',
    ]);
});

it('el 1 de octubre solo es festivo en el cambio de gobierno federal (2030)', function () {
    expect(MandatoryHolidays::forYear(2030))->toHaveKey('2030-10-01')
        ->and(MandatoryHolidays::forYear(2028))->not->toHaveKey('2028-10-01')
        ->and(MandatoryHolidays::forYear(2029))->not->toHaveKey('2029-10-01');
});

it('CA-FES-02 sembrar 2027 crea el 15/03/2027 y no duplica al repetirse', function () {
    signIn(User::factory()->admin()->create());

    $this->post(route('admin.holidays.seed'), ['year' => 2027])->assertRedirect();
    expect(Holiday::whereYear('holiday_date', 2027)->count())->toBe(7)
        ->and(Holiday::whereDate('holiday_date', '2027-03-15')->exists())->toBeTrue();

    Holiday::whereDate('holiday_date', '2027-05-01')->update(['name' => 'Editado']);
    $this->post(route('admin.holidays.seed'), ['year' => 2027]);
    expect(Holiday::count())->toBe(7)->and(Holiday::whereDate('holiday_date', '2027-05-01')->value('name'))->toBe('Editado');
});

it('RF-FES-01 el administrador agrega, edita y elimina festivos; la fecha es única', function () {
    signIn(User::factory()->admin()->create());

    $this->post(route('admin.holidays.store'), ['holiday_date' => '2026-12-12', 'name' => 'Día local', 'is_paid' => 1])->assertSessionHasNoErrors();
    $holiday = Holiday::firstOrFail();
    $this->post(route('admin.holidays.store'), ['holiday_date' => '2026-12-12', 'name' => 'Otro'])->assertSessionHasErrors('holiday_date');

    $this->put(route('admin.holidays.update', $holiday), ['holiday_date' => '2026-12-13', 'name' => 'Día local', 'is_paid' => 0])->assertSessionHasNoErrors();
    expect($holiday->fresh())->is_paid->toBeFalse()->and($holiday->fresh()->holiday_date->toDateString())->toBe('2026-12-13');

    $this->delete(route('admin.holidays.destroy', $holiday));
    expect(Holiday::count())->toBe(0);
});

it('RN-FES-01 una fecha festiva se detecta para que no genere faltas ni retardos', function () {
    Holiday::create(['holiday_date' => '2027-03-15', 'name' => 'Natalicio de Benito Juárez']);

    expect(Holiday::isHoliday('2027-03-15'))->toBeTrue()->and(Holiday::isHoliday('2027-03-16'))->toBeFalse();
});

it('solo el administrador gestiona festivos', function () {
    signIn(User::factory()->supervisor()->create());
    $this->get(route('admin.holidays.index'))->assertForbidden();
    $this->post(route('admin.holidays.seed'), ['year' => 2027])->assertForbidden();
});
