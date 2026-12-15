<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** [Paket 48] Namuna turi: bo'tana, ruda, kek, suv … va u qabul qilinadigan holatlar */
class SampleType extends Model
{
    protected $fillable = [
        'code', 'name_ru', 'name_uz', 'name_en', 'laboratory_id',
        'default_amount', 'hazard', 'notes', 'sort_order', 'is_active',
    ];

    protected $casts = ['is_active' => 'boolean'];

    public function states(): BelongsToMany
    {
        return $this->belongsToMany(SampleState::class, 'sample_type_states')
            ->withTimestamps()->orderBy('sample_states.sort_order');
    }

    public function laboratory(): BelongsTo
    {
        return $this->belongsTo(Laboratory::class);
    }
}
