<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** [Paket 51] Nazorat rejasi: qaysi nuqtalardan qachon qanday namuna keladi */
class ControlPlan extends Model
{
    protected $fillable = [
        'code', 'name_ru', 'name_uz', 'name_en', 'laboratory_id', 'laboratory_group_id', 'customer_department_id',
        'receive_point_id', 'sample_type_id', 'sample_state_id', 'state_of_matter', 'worksheet_template_id',
        'late_minutes', 'notes', 'sort_order', 'is_active',
        'is_confidential', // [P53]
    ];

    protected $casts = [
        'laboratory_id' => 'integer', 'laboratory_group_id' => 'integer', 'customer_department_id' => 'integer',
        'receive_point_id' => 'integer', 'sample_type_id' => 'integer', 'sample_state_id' => 'integer',
        'worksheet_template_id' => 'integer', 'late_minutes' => 'integer', 'sort_order' => 'integer', 'is_active' => 'boolean',
    ];

    public function points(): HasMany
    {
        return $this->hasMany(ControlPlanPoint::class)->orderBy('sort_order')->orderBy('id');
    }

    public function rules(): HasMany
    {
        return $this->hasMany(ControlPlanRule::class)->orderBy('sort_order')->orderBy('id');
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(LaboratoryGroup::class, 'laboratory_group_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(CustomerDepartment::class, 'customer_department_id');
    }
}
