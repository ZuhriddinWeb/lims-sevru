<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** [Paket 51] Kutilayotgan namuna (rejadan): kutilmoqda | qabul | kelmadi | o'tkazildi */
class ControlSample extends Model
{
    protected $fillable = [
        'control_plan_id', 'point_id', 'due_at', 'shift_date', 'lab_shift_id', 'element_ids', 'status',
        'received_at', 'received_by', 'skip_reason', 'sample_id',
    ];

    protected $casts = [
        'control_plan_id' => 'integer', 'point_id' => 'integer', 'lab_shift_id' => 'integer', 'sample_id' => 'integer',
        'received_by' => 'integer', 'due_at' => 'datetime', 'shift_date' => 'date', 'received_at' => 'datetime', 'element_ids' => 'array',
    ];

    public function point(): BelongsTo
    {
        return $this->belongsTo(ControlPlanPoint::class, 'point_id');
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(ControlPlan::class, 'control_plan_id');
    }
}
