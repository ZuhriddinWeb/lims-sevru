<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** [Paket 51] Reja qoidasi: nuqtalar × soatlar × hafta kunlari × elementlar */
class ControlPlanRule extends Model
{
    protected $fillable = ['control_plan_id', 'title', 'times', 'weekdays', 'point_ids', 'element_ids', 'note', 'sort_order', 'is_active'];

    protected $casts = [
        'control_plan_id' => 'integer', 'times' => 'array', 'weekdays' => 'array', 'point_ids' => 'array',
        'element_ids' => 'array', 'sort_order' => 'integer', 'is_active' => 'boolean',
    ];
}
