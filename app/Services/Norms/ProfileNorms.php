<?php

namespace App\Services\Norms;

use App\Models\Sample;
use App\Models\TestProfile;
use Illuminate\Support\Facades\DB;

/**
 * [Paket 52] Profil elementlari me'yori: natija chegaradan chiqqanini belgilash.
 * Me'yor profilda saqlanadi (test_profile_element.norm_min / norm_max) — reagent TU/GOST talabi yoki sex chegarasi.
 * Faqat min yoki faqat max ham bo'lishi mumkin (masalan: «kamida 98 %», «ko'pi bilan 0,5 %»).
 */
class ProfileNorms
{
    /** @return array<int, array{min: ?float, max: ?float, note: ?string}> element_id bo'yicha */
    public static function forProfile(?int $profileId): array
    {
        if (! $profileId || ! TestProfile::hasNorms()) {
            return [];
        }

        return DB::table('test_profile_element')->where('test_profile_id', $profileId)
            ->where(fn ($q) => $q->whereNotNull('norm_min')->orWhereNotNull('norm_max'))
            ->get(['element_id', 'norm_min', 'norm_max', 'norm_note'])
            ->mapWithKeys(fn ($r) => [(int) $r->element_id => [
                'min' => $r->norm_min !== null ? (float) $r->norm_min : null,
                'max' => $r->norm_max !== null ? (float) $r->norm_max : null,
                'note' => $r->norm_note,
            ]])->all();
    }

    /** 'ok' | 'low' | 'high' | null (natija yoki me'yor yo'q) */
    public static function assess($value, ?array $norm): ?string
    {
        if (! $norm || $value === null || $value === '' || ! is_numeric($value)) {
            return null;
        }
        $v = (float) $value;
        if ($norm['min'] !== null && $v < $norm['min']) {
            return 'low';
        }
        if ($norm['max'] !== null && $v > $norm['max']) {
            return 'high';
        }

        return ($norm['min'] !== null || $norm['max'] !== null) ? 'ok' : null;
    }

    /** Proba elementlariga «norm» va «assessment» qo'shadi (sampleElements yuklangan bo'lishi kerak) */
    public static function decorate(Sample $sample): Sample
    {
        $norms = self::forProfile($sample->test_profile_id ? (int) $sample->test_profile_id : null);
        foreach ($sample->sampleElements ?? [] as $se) {
            $norm = $norms[(int) $se->element_id] ?? null;
            $se->setAttribute('norm', $norm);
            $se->setAttribute('assessment', $se->status === 'done' ? self::assess($se->result_value, $norm) : null);
        }

        return $sample;
    }
}
