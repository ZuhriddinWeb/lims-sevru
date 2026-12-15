<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class TestProfile extends Model
{
    use HasFactory;

    protected $fillable = [
        'code', 'name_ru', 'name_uz', 'name_en', 'object_type',
        'laboratory_id', 'is_default', 'is_active', 'sort_order',
        'sample_type_id', 'sample_state_id', // [P48]
        'journal_no', // [P52] qog'oz jurnal raqami
    ];

    protected $casts = [
        'is_default' => 'boolean',
        'is_active'  => 'boolean',
    ];

    public function elements(): BelongsToMany
    {
        $rel = $this->belongsToMany(Element::class, 'test_profile_element');

        return self::hasNorms() ? $rel->withPivot('norm_min', 'norm_max', 'norm_note') : $rel; // [P52] me'yorlar
    }

    /** [P52] Me'yor ustunlari bormi (migratsiyadan oldin ham ishlasin) */
    public static function hasNorms(): bool
    {
        static $has = null;

        return $has ??= \Illuminate\Support\Facades\Schema::hasColumn('test_profile_element', 'norm_min');
    }

    /** [P42] Mas'ul guruhlar — tartib bo'yicha (1-si sukut bo'yicha tanlanadi) */
    public function groups(): BelongsToMany
    {
        return $this->belongsToMany(LaboratoryGroup::class, 'test_profile_groups')
            ->withPivot('sort_order')->withTimestamps()->orderBy('test_profile_groups.sort_order');
    }

    public function laboratory(): BelongsTo
    {
        return $this->belongsTo(Laboratory::class);
    }

    /** [P48] Namuna turi va holati */
    public function sampleType(): BelongsTo
    {
        return $this->belongsTo(SampleType::class);
    }

    public function sampleState(): BelongsTo
    {
        return $this->belongsTo(SampleState::class);
    }
}
