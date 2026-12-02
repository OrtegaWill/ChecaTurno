<?php

declare(strict_types=1);

use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class)->in('Feature')
    ->beforeEach(fn () => $this->seed(RoleSeeder::class));
pest()->extend(TestCase::class)->use(RefreshDatabase::class)->in('Unit');
