<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** [Paket 51] Rejadagi namuna olish nuqtasi */
class ControlPlanPoint extends Model
{
    protected $fillable = ['control_plan_id', 'code', 'name', 'sort_order', 'is_active'];

    protected $casts = ['control_plan_id' => 'integer', 'sort_order' => 'integer', 'is_active' => 'boolean'];
}
