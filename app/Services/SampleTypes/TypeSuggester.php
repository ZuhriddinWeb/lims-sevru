<?php

namespace App\Services\SampleTypes;

use App\Models\SampleState;
use App\Models\SampleType;
use App\Models\TestProfile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * [Paket 48] Namuna turi yordamchilari:
 *  - eski profillarga nomidan tur va holat taklif qilish («Bo'tana Au» → Bo'tana);
 *  - hali tur yo'q bo'lsa — profillarda takrorlanadigan birinchi so'zdan yangi tur nomzodlari;
 *  - profil holati tur holatlaridan bo'lishini tekshirish (bitta bo'lsa — avtomatik).
 */
class TypeSuggester
{
    /** Kichik harf, apostrof turlarini bittaga, ortiqcha bo'shliqlarsiz */
    public static function normalize(?string $s): string
    {
        $s = mb_strtolower((string) $s, 'UTF-8');
        $s = str_replace(['ʻ', 'ʼ', '‘', '’', '`', '´', 'ʹ'], "'", $s);
        $s = preg_replace('/[\s\x{00A0}]+/u', ' ', $s);

        return trim($s);
    }

    /** $needle $haystack da alohida so'z (yoki so'z boshlanishi) sifatida bormi */
    private static function containsWord(string $haystack, string $needle): bool
    {
        if ($needle === '' || mb_strlen($needle) < 2) {
            return false;
        }

        return (bool) preg_match('/(^|[^\p{L}\p{N}\'])' . preg_quote($needle, '/') . '($|[^\p{L}\p{N}\'])/u', $haystack);
    }

    /** Nom asosida noyob kod: «Bo'tana» → BOTANA, band bo'lsa BOTANA_2 … */
    public static function uniqueCode(string $name): string
    {
        $base = strtoupper(Str::of(Str::ascii(str_replace(["'", 'ʻ', 'ʼ', '‘', '’'], '', $name)))->slug('_')->limit(40, '')->toString());
        $base = $base !== '' ? $base : 'TUR';
        $code = $base;
        for ($i = 2; SampleType::where('code', $code)->exists(); $i++) {
            $code = $base . '_' . $i;
        }

        return $code;
    }

    /**
     * Profil holatini tekshiradi va kerak bo'lsa avtomatik tanlaydi.
     * Tur yo'q — holat ham bo'lmaydi; turda bitta holat — o'sha; holat turda yo'q — xato.
     */
    public static function resolveState(?int $typeId, ?int $stateId, string $field = 'sample_state_id'): ?int
    {
        if (! $typeId) {
            return null;
        }
        $allowed = DB::table('sample_type_states')->where('sample_type_id', $typeId)->pluck('sample_state_id')->map(fn ($v) => (int) $v)->all();
        if (! $stateId) {
            return count($allowed) === 1 ? $allowed[0] : null;
        }
        if (! in_array((int) $stateId, $allowed, true)) {
            throw ValidationException::withMessages([$field => ["Bu holat tanlangan namuna turi uchun belgilanmagan"]]);
        }

        return (int) $stateId;
    }

    /** Tur yo'q profillar uchun takliflar va yangi tur nomzodlari */
    public function suggest(): array
    {
        $types = SampleType::with('states')->where('is_active', true)->get();
        $typeNames = [];
        foreach ($types as $t) {
            foreach (['name_uz', 'name_ru', 'name_en', 'code'] as $f) {
                $n = self::normalize($t->{$f});
                if (mb_strlen($n) >= 2) {
                    $typeNames[] = [$t, $n];
                }
            }
        }
        $states = SampleState::where('is_active', true)->get();

        $items = [];
        $unmatched = [];
        $profiles = TestProfile::whereNull('sample_type_id')->orderBy('sort_order')->orderBy('id')->get();
        foreach ($profiles as $p) {
            $texts = array_map(fn ($f) => self::normalize($p->{$f}), ['name_uz', 'name_ru', 'name_en', 'code']);
            $best = null;
            $bestLen = 0;
            foreach ($typeNames as [$t, $n]) {
                foreach ($texts as $text) {
                    if (mb_strlen($n) > $bestLen && self::containsWord($text, $n)) {
                        $best = $t;
                        $bestLen = mb_strlen($n);
                    }
                }
            }
            $stateId = null;
            if ($best) {
                $allowed = $best->states->pluck('id')->all();
                foreach ($states as $s) {
                    if (! in_array($s->id, $allowed, true)) {
                        continue;
                    }
                    foreach ([$s->name_uz, $s->name_ru, $s->name_en] as $sn) {
                        $sn = self::normalize($sn);
                        // «Quyuq (pulpa)» → «quyuq»: qavsdagi izohsiz ham qidiriladi
                        $short = trim(preg_replace('/\s*\(.*$/u', '', $sn));
                        foreach ($texts as $text) {
                            if (self::containsWord($text, $sn) || self::containsWord($text, $short)) {
                                $stateId = $s->id;
                                break 3;
                            }
                        }
                    }
                }
                $stateId = $stateId ?? (count($allowed) === 1 ? $allowed[0] : null);
            } else {
                $unmatched[] = $p;
            }
            $items[] = [
                'id' => $p->id, 'code' => $p->code,
                'name_uz' => $p->name_uz, 'name_ru' => $p->name_ru, 'name_en' => $p->name_en,
                'suggested_type_id' => $best?->id, 'suggested_state_id' => $stateId,
            ];
        }

        return ['items' => $items, 'candidates' => $this->candidates($unmatched)];
    }

    /** Mos tur topilmagan profillarda 2 va undan ko'p takrorlangan birinchi so'z — yangi tur nomzodi */
    private function candidates(array $profiles): array
    {
        $first = function (?string $name): string {
            $name = trim((string) $name);
            $parts = preg_split('/\s+[—–\-·:]\s+|\s+|[(,]/u', $name, 2);

            return trim($parts[0] ?? '', " \t—–-·:");
        };
        $groups = [];
        foreach ($profiles as $p) {
            $uz = $first($p->name_uz);
            $key = self::normalize($uz);
            if (mb_strlen($key) < 3 || preg_match('/^\d/u', $key)) {
                continue;
            }
            $groups[$key] ??= ['name_uz' => $uz, 'ru' => [], 'en' => [], 'profile_ids' => []];
            $groups[$key]['ru'][] = $first($p->name_ru);
            $groups[$key]['en'][] = $first($p->name_en);
            $groups[$key]['profile_ids'][] = $p->id;
        }
        $mostCommon = function (array $list, string $fallback): string {
            $list = array_filter($list, fn ($v) => $v !== '');
            if (! $list) {
                return $fallback;
            }
            $counts = array_count_values($list);
            arsort($counts);

            return (string) array_key_first($counts);
        };
        $out = [];
        foreach ($groups as $g) {
            if (count($g['profile_ids']) < 2) {
                continue;
            }
            $out[] = [
                'name_uz' => $g['name_uz'],
                'name_ru' => $mostCommon($g['ru'], $g['name_uz']),
                'name_en' => $mostCommon($g['en'], $g['name_uz']),
                'count' => count($g['profile_ids']),
                'profile_ids' => $g['profile_ids'],
            ];
        }
        usort($out, fn ($a, $b) => $b['count'] <=> $a['count']);

        return $out;
    }
}
