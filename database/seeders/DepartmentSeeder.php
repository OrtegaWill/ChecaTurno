<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Department;
use Illuminate\Database\Seeder;

/** RF-CAT-02: único registro precargado, para facilitar el arranque. */
class DepartmentSeeder extends Seeder
{
    public function run(): void
    {
        Department::firstOrCreate(['name' => 'General'], ['description' => 'Departamento inicial', 'is_active' => true]);
    }
}
