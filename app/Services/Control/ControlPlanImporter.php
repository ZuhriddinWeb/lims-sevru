<?php

namespace App\Services\Control;

use App\Models\ControlPlan;
use App\Models\ControlPlanPoint;
use App\Models\ControlPlanRule;
use App\Models\Element;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * [Paket 51] Nazorat rejasini JSON fayldan kiritish (zavodlar o'z rejasini shu shaklda tayyorlaydi; FNG — namuna).
 *
 * {
 *   "code": "FNG-505", "name_uz": "…", "name_ru": "…", "name_en": "…",
 *   "laboratory": "ZML", "group": "FNG", "department": "S3",          // kodlar (ixtiyoriy; buyruq parametri ustun)
 *   "sample_type": "BOTANA", "sample_state": "liquid", "state_of_matter": "liquid", "late_minutes": 30,
 *   "points": ["505-1", {"code": "505-2", "name": "…"}],
 *   "rules": [{"title": "…", "times": ["08:00"], "weekdays": [1], "points": ["505-1"],
 *              "elements": [["Erigan oltin (Au)", "Au"]], "active": true, "note": "…"}]
 * }
 * Element: satr yoki muqobillar ro'yxati — avval nomi (uz/ru/en) aynan, keyin belgisi bo'yicha qidiriladi.
 * Topilmagan yoki bir nechtasiga mos kelgan element — hisobotda; qoida faqat topilganlar bilan saqlanadi.
 * Qayta kiritish xavfsiz: reja kodi bo'yicha yangilanadi, nuqtalar kodi bo'yicha qo'shiladi, qoidalar almashtiriladi.
 */
class ControlPlanImporter
{
    private $elements = null;

    /** @return array{plan: ?ControlPlan, report: array} */
    public function import(array $data, array $override = [], bool $dry = false): array
    {
        $report = ['errors' => [], 'warnings' => [], 'points' => 0, 'rules' => 0, 'missing_elements' => []];
        $code = trim((string) ($data['code'] ?? ''));
        if ($code === '' || empty($data['name_uz'])) {
            $report['errors'][] = 'Faylda "code" va "name_uz" bo\'lishi shart';

            return ['plan' => null, 'report' => $report];
        }
        $ref = fn (string $table, $value, string $what) => $this->lookup($table, $value, $what, $report);
        $header = [
            'name_uz' => $data['name_uz'], 'name_ru' => $data['name_ru'] ?? $data['name_uz'], 'name_en' => $data['name_en'] ?? $data['name_uz'],
            'laboratory_id' => $ref('laboratories', $override['laboratory'] ?? $data['laboratory'] ?? null, 'laboratoriya'),
            'laboratory_group_id' => $ref('laboratory_groups', $override['group'] ?? $data['group'] ?? null, 'guruh'),
            'customer_department_id' => $ref('customer_departments', $override['department'] ?? $data['department'] ?? null, "bo'lim"),
            'sample_type_id' => Schema::hasTable('sample_types') ? $ref('sample_types', $data['sample_type'] ?? null, 'namuna turi') : null,
            'sample_state_id' => Schema::hasTable('sample_states') ? $ref('sample_states', $data['sample_state'] ?? null, 'namuna holati') : null,
            'state_of_matter' => in_array($data['state_of_matter'] ?? 'liquid', ['liquid', 'solid'], true) ? ($data['state_of_matter'] ?? 'liquid') : 'liquid',
            'late_minutes' => max(0, (int) ($data['late_minutes'] ?? 30)),
            'notes' => $data['notes'] ?? null,
            'is_active' => (bool) ($data['active'] ?? true),
        ];

        $points = [];
        foreach ((array) ($data['points'] ?? []) as $i => $p) {
            $pc = trim((string) (is_array($p) ? ($p['code'] ?? '') : $p));
            if ($pc !== '') {
                $points[$pc] = ['code' => $pc, 'name' => is_array($p) ? ($p['name'] ?? null) : null, 'sort_order' => $i + 1];
            }
        }
        $rules = [];
        foreach ((array) ($data['rules'] ?? []) as $i => $r) {
            $elements = [];
            foreach ((array) ($r['elements'] ?? []) as $spec) {
                $id = $this->element($spec, $report);
                if ($id) {
                    $elements[] = $id;
                }
            }
            $unknown = array_diff((array) ($r['points'] ?? []), array_keys($points));
            if ($unknown) {
                $report['warnings'][] = ($r['title'] ?? "#$i") . ': rejada yo\'q nuqtalar — ' . implode(', ', $unknown);
            }
            $rules[] = [
                'title' => $r['title'] ?? ('Qoida ' . ($i + 1)), 'times' => array_values((array) ($r['times'] ?? [])),
                'weekdays' => ! empty($r['weekdays']) ? array_values(array_map('intval', $r['weekdays'])) : null,
                'point_codes' => ! empty($r['points']) ? array_values(array_intersect((array) $r['points'], array_keys($points))) : null,
                'element_ids' => array_values(array_unique($elements)),
                'note' => $r['note'] ?? null, 'is_active' => (bool) ($r['active'] ?? true) && $elements, 'sort_order' => $i + 1,
            ];
        }
        $report['points'] = count($points);
        $report['rules'] = count($rules);
        if ($dry || $report['errors']) {
            return ['plan' => null, 'report' => $report];
        }

        $plan = DB::transaction(function () use ($code, $header, $points, $rules) {
            $plan = ControlPlan::firstOrNew(['code' => $code]);
            $plan->fill($header)->save();
            $ids = [];
            foreach ($points as $pc => $p) {
                $pt = ControlPlanPoint::firstOrNew(['control_plan_id' => $plan->id, 'code' => $pc]);
                $pt->fill(['name' => $p['name'] ?? $pt->name, 'sort_order' => $p['sort_order'], 'is_active' => true])->save();
                $ids[$pc] = $pt->id;
            }
            ControlPlanRule::where('control_plan_id', $plan->id)->delete();
            foreach ($rules as $r) {
                ControlPlanRule::create([
                    'control_plan_id' => $plan->id, 'title' => $r['title'], 'times' => $r['times'], 'weekdays' => $r['weekdays'],
                    'point_ids' => $r['point_codes'] !== null ? array_values(array_map(fn ($c) => $ids[$c], $r['point_codes'])) : null,
                    'element_ids' => $r['element_ids'], 'note' => $r['note'], 'sort_order' => $r['sort_order'], 'is_active' => $r['is_active'],
                ]);
            }

            return $plan;
        });

        return ['plan' => $plan, 'report' => $report];
    }

    private function lookup(string $table, $value, string $what, array &$report): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        $q = DB::table($table)->where('code', $value);
        if (Schema::hasColumn($table, 'deleted_at')) {
            $q->whereNull('deleted_at');
        }
        $id = $q->value('id');
        if (! $id) {
            $report['warnings'][] = "{$what} «{$value}» topilmadi — bo'sh qoldirildi, keyin rejada tanlang";
        }

        return $id ? (int) $id : null;
    }

    /** «Fe²⁺» = «Fe2+», katta-kichik harf, bo'shliqlar farqi yo'q */
    public static function norm(?string $s): string
    {
        $map = ['⁰' => '0', '¹' => '1', '²' => '2', '³' => '3', '⁴' => '4', '⁵' => '5', '⁶' => '6', '⁷' => '7', '⁸' => '8', '⁹' => '9', '⁺' => '+', '⁻' => '-',
            '₀' => '0', '₁' => '1', '₂' => '2', '₃' => '3', '₄' => '4', '₅' => '5', '₆' => '6', '₇' => '7', '₈' => '8', '₉' => '9',
            'ʻ' => "'", 'ʼ' => "'", '‘' => "'", '’' => "'"];

        return mb_strtolower(preg_replace('/\s+/u', '', strtr((string) $s, $map)));
    }

    private function element($spec, array &$report): ?int
    {
        $alts = array_values(array_filter(array_map('strval', is_array($spec) ? $spec : [$spec])));
        $all = $this->elements ??= Element::query()->get(['id', 'symbol', 'name_uz', 'name_ru', 'name_en', 'is_active']);
        foreach ($alts as $alt) {
            $n = self::norm($alt);
            $byName = $all->filter(fn ($e) => in_array($n, [self::norm($e->name_uz), self::norm($e->name_ru), self::norm($e->name_en)], true));
            if ($byName->count() === 1) {
                return (int) $byName->first()->id;
            }
            $bySym = $all->filter(fn ($e) => self::norm($e->symbol) === $n);
            if ($bySym->count() === 1) {
                return (int) $bySym->first()->id;
            }
            if ($bySym->count() > 1) {
                $report['warnings'][] = "«{$alt}» belgisi bir nechta elementga mos: " . $bySym->map(fn ($e) => $e->name_uz)->implode(', ') . ' — faylda aniq nomini yozing';
            }
        }
        $report['missing_elements'][] = implode(' / ', $alts);

        return null;
    }
}
