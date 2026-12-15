<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** [Paket 50] Buyurtmachi yo'nalishi: qaysi nuqtadan qanday namuna qaysi qabul nuqtasiga */
class DepartmentRoute extends Model
{
    protected $fillable = [
        'customer_department_id', 'title', 'container_no', 'default_code', 'svodka_point_id',
        'sample_type_id', 'sample_state_id', 'test_profile_id', 'laboratory_group_id', 'receive_point_id',
        'sort_order', 'is_active',
    ];

    protected $casts = [
        'customer_department_id' => 'integer', 'svodka_point_id' => 'integer', 'sample_type_id' => 'integer',
        'sample_state_id' => 'integer', 'test_profile_id' => 'integer', 'laboratory_group_id' => 'integer',
        'receive_point_id' => 'integer', 'sort_order' => 'integer', 'is_active' => 'boolean',
    ];

    public function department(): BelongsTo
    {
        return $this->belongsTo(CustomerDepartment::class, 'customer_department_id');
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(TestProfile::class, 'test_profile_id');
    }

    public function sampleType(): BelongsTo
    {
        return $this->belongsTo(SampleType::class);
    }

    public function sampleState(): BelongsTo
    {
        return $this->belongsTo(SampleState::class);
    }

    public function receivePoint(): BelongsTo
    {
        return $this->belongsTo(ReceivePoint::class);
    }
}
