<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** [Paket 49] Qabul nuqtasi — laboratoriyaning namuna qabul qiladigan xonasi; bir yoki bir nechta guruh uchun */
class ReceivePoint extends Model
{
    protected $fillable = [
        'code', 'name_ru', 'name_uz', 'name_en', 'laboratory_id',
        'building', 'room', 'work_hours', 'notes', 'sort_order', 'is_active',
    ];

    protected $casts = ['is_active' => 'boolean', 'laboratory_id' => 'integer'];

    public function groups(): BelongsToMany
    {
        return $this->belongsToMany(LaboratoryGroup::class, 'receive_point_groups')
            ->withPivot('sort_order')->withTimestamps()->orderBy('receive_point_groups.sort_order');
    }

    public function laboratory(): BelongsTo
    {
        return $this->belongsTo(Laboratory::class);
    }

    /** Qisqa ko'rinish: id, kod, nomlar, bino va xona */
    public function brief(): array
    {
        return [
            'id' => (int) $this->id, 'code' => $this->code,
            'name_uz' => $this->name_uz, 'name_ru' => $this->name_ru, 'name_en' => $this->name_en,
            'building' => $this->building, 'room' => $this->room, 'work_hours' => $this->work_hours,
        ];
    }
}
