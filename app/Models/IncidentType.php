<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['code', 'name', 'description', 'is_system_generated', 'is_active'])]
class IncidentType extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['is_system_generated' => 'boolean', 'is_active' => 'boolean'];
    }
}
