<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** [Paket 48] Namuna holati: suyuq, quyuq (pulpa), qattiq, kukun, eritma … */
class SampleState extends Model
{
    protected $fillable = ['code', 'name_ru', 'name_uz', 'name_en', 'matter', 'sort_order', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];
}
