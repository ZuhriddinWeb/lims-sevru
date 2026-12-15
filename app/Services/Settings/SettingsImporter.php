<?php

namespace App\Services\Settings;

use App\Models\CustomerDepartment;
use App\Models\DepartmentRoute;
use App\Models\Element;
use App\Models\SampleType;
use App\Models\TestProfile;
use App\Services\Control\ControlPlanImporter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * [Paket 52] Zavod sozlamasini bitta JSON fayldan kiritish: elementlar, buyurtmachi bo'limlar, namuna turlari,
 * sinov profillari (me'yor va jurnal raqami bilan), kiosk yo'nalishlari. FNG reagentlari — namuna fayl.
 *
 * Qoidalar (qayta kiritish xavfsiz):
 *  - element: nomi (uz/ru/en) yoki yagona belgisi bo'yicha topiladi; topilmasa yaratiladi; mavjudiga TEGILMAYDI;
 *  - bo'lim, tur, profil: kodi bo'yicha; bo'lsa — fayldagi maydonlar bilan yangilanadi;
 *  - profil elementlari: fayldagilar qo'shiladi, me'yori fayldan; profildagi boshqa elementlar o'chirilmaydi;
 *  - yo'nalish: (bo'lim, kioskdagi nomi) bo'yicha.
 * Topilmagan laboratoriya / guruh / nuqta — ogohlantirish, maydon bo'sh qoladi.
 */
class SettingsImporter
{
    private array $report;
    private $elements = null;
    private array $stateIds = [];

    public function import(array $data, bool $dry = false): array
    {
        $this->report = ['created' => [], 'updated' => [], 'warnings' => [], 'errors' => []];
        $this->elements = null; // dry-run orqaga qaytarilgani uchun har safar qayta o'qiladi
        $needs = ['sample_types' => 'sample_types', 'routes' => 'department_routes'];
        foreach ($needs as $key => $table) {
            if (! empty($data[$key]) && ! Schema::hasTable($table)) {
                $this->report['errors'][] = "«{$key}» uchun {$table} jadvali yo'q — avval: php artisan migrate";
            }
        }
        if ($this->report['errors']) {
            return $this->report;
        }
        if (Schema::hasTable('sample_states')) {
            $this->stateIds = DB::table('sample_states')->pluck('id', 'code')->map(fn ($v) => (int) $v)->all();
        }

        DB::beginTransaction();
        try {
            foreach ((array) ($data['elements'] ?? []) as $e) {
                $this->element($e, true);
            }
            foreach ((array) ($data['departments'] ?? []) as $d) {
                $this->department($d);
            }
            foreach ((array) ($data['sample_types'] ?? []) as $t) {
                $this->sampleType($t);
            }
            foreach ((array) ($data['profiles'] ?? []) as $p) {
                $this->profile($p);
            }
            foreach ((array) ($data['routes'] ?? []) as $r) {
                $this->route($r);
            }
            $dry || $this->report['errors'] ? DB::rollBack() : DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }

        return $this->report;
    }

    /* ---------------------------------------------------------------- yordamchilar */

    private function idByCode(string $table, $code, string $what): ?int
    {
        if ($code === null || $code === '') {
            return null;
        }
        $q = DB::table($table)->where('code', $code);
        if (Schema::hasColumn($table, 'deleted_at')) {
            $q->whereNull('deleted_at');
        }
        $id = $q->value('id');
        if (! $id) {
            $this->report['warnings'][] = "{$what} «{$code}» topilmadi — bo'sh qoldirildi";
        }

        return $id ? (int) $id : null;
    }

    private function stateId($code, string $ctx): ?int
    {
        if (! $code) {
            return null;
        }
        if (! isset($this->stateIds[$code])) {
            $this->report['warnings'][] = "{$ctx}: holat «{$code}» yo'q (bor: " . implode(', ', array_keys($this->stateIds)) . ')';

            return null;
        }

        return $this->stateIds[$code];
    }

    private function names(array $x): array
    {
        $uz = trim((string) ($x['name_uz'] ?? ''));

        return ['name_uz' => $uz, 'name_ru' => trim((string) ($x['name_ru'] ?? '')) ?: $uz, 'name_en' => trim((string) ($x['name_en'] ?? '')) ?: $uz];
    }

    /**
     * Element: obyekt ({name_uz, name_ru, name_en, symbol, unit}) yoki satr / muqobillar ro'yxati (faqat qidiruv).
     */
    private function element($spec, bool $create): ?int
    {
        $this->elements ??= Element::query()->get(['id', 'symbol', 'name_uz', 'name_ru', 'name_en']);
        $n = fn ($s) => ControlPlanImporter::norm($s);
        $alts = is_array($spec) && array_is_list($spec) ? $spec : (is_array($spec) ? array_filter([$spec['name_uz'] ?? null, $spec['name_ru'] ?? null, $spec['name_en'] ?? null]) : [$spec]);
        foreach ($alts as $alt) {
            $hit = $this->elements->filter(fn ($e) => in_array($n($alt), [$n($e->name_uz), $n($e->name_ru), $n($e->name_en)], true));
            if ($hit->count() === 1) {
                return (int) $hit->first()->id;
            }
        }
        $isDef = is_array($spec) && ! array_is_list($spec); // nomlari bilan ta'rif: belgisi bo'yicha qidirilmaydi (NaCN reagent ≠ jarayon NaCN)
        $symbol = $isDef ? ($spec['symbol'] ?? null) : null;
        foreach ($isDef ? [] : array_filter(is_array($spec) ? $spec : [$spec]) as $sym) {
            $hit = $this->elements->filter(fn ($e) => $n($e->symbol) === $n($sym));
            if ($hit->count() === 1) {
                return (int) $hit->first()->id;
            }
        }
        if (! $create || ! is_array($spec) || array_is_list($spec) || empty($spec['name_uz'])) {
            $this->report['errors'][] = 'Element topilmadi: ' . (is_array($spec) ? implode(' / ', array_filter((array) (array_is_list($spec) ? $spec : [$spec['name_uz'] ?? '?']))) : $spec)
                . ' — faylning «elements» qismiga qo\'shing yoki nomini to\'g\'rilang';

            return null;
        }
        $el = Element::create($this->names($spec) + [
            'symbol' => $symbol, 'default_unit' => $spec['unit'] ?? null, 'is_active' => true,
            'sort_order' => (int) Element::max('sort_order') + 1,
        ]);
        $this->elements->push($el);
        $this->report['created'][] = "element: {$el->name_uz}";

        return (int) $el->id;
    }

    private function department(array $d): void
    {
        $code = trim((string) ($d['code'] ?? ''));
        if ($code === '' || empty($d['name'])) {
            $this->report['errors'][] = "Bo'lim: «code» va «name» shart";

            return;
        }
        $dep = CustomerDepartment::firstOrNew(['code' => $code]);
        $new = ! $dep->exists;
        $dep->fill(['name' => $d['name'], 'is_active' => (bool) ($d['active'] ?? true)] + array_filter(['notes' => $d['notes'] ?? null]))->save();
        $this->report[$new ? 'created' : 'updated'][] = "bo'lim: {$code}";
    }

    private function sampleType(array $t): void
    {
        $code = trim((string) ($t['code'] ?? ''));
        if ($code === '' || empty($t['name_uz'])) {
            $this->report['errors'][] = 'Namuna turi: «code» va «name_uz» shart';

            return;
        }
        $type = SampleType::firstOrNew(['code' => $code]);
        $new = ! $type->exists;
        $type->fill($this->names($t) + [
            'laboratory_id' => $this->idByCode('laboratories', $t['laboratory'] ?? null, 'laboratoriya'),
            'default_amount' => $t['default_amount'] ?? $type->default_amount, 'hazard' => $t['hazard'] ?? $type->hazard,
            'is_active' => (bool) ($t['active'] ?? true),
        ])->save();
        $ids = array_values(array_filter(array_map(fn ($s) => $this->stateId($s, "Tur {$code}"), (array) ($t['states'] ?? []))));
        if ($ids) {
            $type->states()->syncWithoutDetaching($ids);
        }
        $this->report[$new ? 'created' : 'updated'][] = "namuna turi: {$code}";
    }

    private function profile(array $p): void
    {
        $code = trim((string) ($p['code'] ?? ''));
        if ($code === '' || empty($p['name_uz'])) {
            $this->report['errors'][] = 'Profil: «code» va «name_uz» shart';

            return;
        }
        $prof = TestProfile::firstOrNew(['code' => $code]);
        $new = ! $prof->exists;
        $attrs = $this->names($p) + [
            'laboratory_id' => $this->idByCode('laboratories', $p['laboratory'] ?? null, 'laboratoriya'),
            'is_active' => (bool) ($p['active'] ?? true), 'sort_order' => (int) ($p['sort_order'] ?? $prof->sort_order ?? 0),
        ];
        if (Schema::hasColumn('test_profiles', 'sample_type_id')) {
            $attrs['sample_type_id'] = isset($p['type']) ? $this->idByCode('sample_types', $p['type'], 'namuna turi') : $prof->sample_type_id;
            $attrs['sample_state_id'] = isset($p['state']) ? $this->stateId($p['state'], "Profil {$code}") : $prof->sample_state_id;
        }
        if (Schema::hasColumn('test_profiles', 'journal_no') && array_key_exists('journal_no', $p)) {
            $attrs['journal_no'] = $p['journal_no'] !== null ? (string) $p['journal_no'] : null;
        }
        $prof->fill($attrs)->save();

        foreach ((array) ($p['elements'] ?? []) as $item) {
            $spec = is_array($item) && ! array_is_list($item) && array_key_exists('element', $item) ? $item['element'] : $item;
            $eid = $this->element($spec, false);
            if (! $eid) {
                continue;
            }
            $pivot = TestProfile::hasNorms() && is_array($item) && ! array_is_list($item) && array_key_exists('element', $item)
                ? ['norm_min' => $item['min'] ?? null, 'norm_max' => $item['max'] ?? null, 'norm_note' => $item['note'] ?? null]
                : [];
            $exists = DB::table('test_profile_element')->where('test_profile_id', $prof->id)->where('element_id', $eid)->exists();
            $exists
                ? ($pivot && DB::table('test_profile_element')->where('test_profile_id', $prof->id)->where('element_id', $eid)->update($pivot))
                : DB::table('test_profile_element')->insert(['test_profile_id' => $prof->id, 'element_id' => $eid] + $pivot);
        }
        if (! empty($p['groups']) && Schema::hasTable('test_profile_groups')) {
            $sync = [];
            foreach (array_values((array) $p['groups']) as $i => $g) {
                if ($gid = $this->idByCode('laboratory_groups', $g, 'guruh')) {
                    $sync[$gid] = ['sort_order' => $i + 1];
                }
            }
            if ($sync) {
                $prof->groups()->sync($sync);
            }
        }
        $this->report[$new ? 'created' : 'updated'][] = "profil: {$code}";
    }

    private function route(array $r): void
    {
        $depId = $this->idByCode('customer_departments', $r['department'] ?? null, "bo'lim");
        $title = trim((string) ($r['title'] ?? ''));
        if (! $depId || $title === '') {
            $this->report['errors'][] = "Yo'nalish «{$title}»: bo'lim kodi va «title» shart";

            return;
        }
        $profileId = $this->idByCode('test_profiles', $r['profile'] ?? null, 'profil');
        if (! $profileId) {
            $this->report['errors'][] = "Yo'nalish «{$title}»: profil topilmadi";

            return;
        }
        $route = DepartmentRoute::firstOrNew(['customer_department_id' => $depId, 'title' => $title]);
        $new = ! $route->exists;
        $profile = TestProfile::find($profileId);
        $route->fill([
            'container_no' => $r['container'] ?? null, 'default_code' => $r['default_code'] ?? null,
            'test_profile_id' => $profileId,
            'sample_type_id' => isset($r['type']) ? $this->idByCode('sample_types', $r['type'], 'namuna turi') : ($profile->sample_type_id ?? null),
            'sample_state_id' => isset($r['state']) ? $this->stateId($r['state'], "Yo'nalish {$title}") : ($profile->sample_state_id ?? null),
            'laboratory_group_id' => isset($r['group']) ? $this->idByCode('laboratory_groups', $r['group'], 'guruh') : null,
            'receive_point_id' => isset($r['point']) && Schema::hasTable('receive_points') ? $this->idByCode('receive_points', $r['point'], 'qabul nuqtasi') : null,
            'sort_order' => (int) ($r['sort_order'] ?? 0), 'is_active' => (bool) ($r['active'] ?? true),
        ])->save();
        $this->report[$new ? 'created' : 'updated'][] = "yo'nalish: {$title}";
    }
}
