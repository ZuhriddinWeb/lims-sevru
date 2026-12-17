<?php

namespace App\Services\Control;

use App\Models\ControlPlan;
use App\Models\ControlPlanPoint;
use App\Models\ControlSample;
use App\Models\Element;
use App\Models\LabShift;
use App\Models\Sample;
use App\Models\User;
use App\Models\Worksheet;
use App\Models\WorksheetTemplate;
use App\Services\Samples\SampleIntake;
use App\Services\Samples\SampleRequests;
use App\Services\Worksheets\WorksheetService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * [Paket 51] Nazorat rejasi (rejali oqim).
 *
 *  - generate():  rejadan smenaning kutilayotgan namunalarini yaratadi (qayta chaqirish xavfsiz; reja o'zgarsa —
 *                 hali kelmagan namunalar yangilanadi);
 *  - receive():   kutilgan namunalarni qabul qiladi — haqiqiy proba yaratiladi (elementlari bilan); rejada smenalik
 *                 ishchi varaq shabloni bo'lsa — proba smena varag'iga qo'shiladi (varaq to'lsa — keyingisi ochiladi);
 *  - skip():      kelmaydigan namunani sabab bilan o'tkazish (masalan, «reaktor to'xtagan»);
 *  - closeMissed(): smena tugagach kelmaganlar — «kelmadi».
 *
 * Smenalar — «Smenalar» ma'lumotnomasidan (lab_shifts). Smena kiritilmagan bo'lsa — butun sutka bitta oraliq.
 */
class ControlPlans
{
    public function __construct(private SampleRequests $requests, private WorksheetService $worksheets)
    {
    }

    public static function ready(): bool
    {
        return Schema::hasTable('control_plans');
    }

    /* ------------------------------------------------------------------ smenalar */

    /** @return array{0: Carbon, 1: Carbon} smena oralig'i [boshlanish, tugash) */
    public static function window(Carbon $shiftDate, ?LabShift $shift): array
    {
        $d = $shiftDate->copy()->startOfDay();
        if (! $shift) {
            return [$d, $d->copy()->addDay()];
        }
        $start = Carbon::parse($d->toDateString() . ' ' . $shift->start_time);

        return [$start, $start->copy()->addMinutes($shift->minutes())];
    }

    /** Berilgan paytdagi smena: [smena sanasi, smena|null] */
    public static function shiftAt(Carbon $at): array
    {
        $shifts = Schema::hasTable('lab_shifts') ? LabShift::where('is_active', true)->orderBy('sort_order')->orderBy('id')->get() : collect();
        foreach ($shifts as $s) {
            foreach ([$at->copy()->startOfDay(), $at->copy()->subDay()->startOfDay()] as $d) {
                [$a, $b] = self::window($d, $s);
                if ($at->gte($a) && $at->lt($b)) {
                    return [$d, $s];
                }
            }
        }

        return [$at->copy()->startOfDay(), null];
    }

    /* ------------------------------------------------------------------ yaratish */

    /**
     * Smenaning kutilayotgan namunalari. Har (nuqta, soat) — bitta namuna, elementlari shu paytga to'g'ri kelgan
     * qoidalarning birlashmasi (masalan, 08:00 da dushanba: pH, NaCN, Au + Ag).
     * @return int yaratilgan yoki yangilangan yozuvlar soni
     */
    public function generate(ControlPlan $plan, Carbon $shiftDate, ?LabShift $shift): int
    {
        if (! $plan->is_active) {
            return 0;
        }
        [$from, $to] = self::window($shiftDate, $shift);
        $points = $plan->points()->where('is_active', true)->get()->keyBy('id');
        $want = []; // "pointId|Y-m-d H:i" => [elementIds]
        foreach ($plan->rules()->where('is_active', true)->get() as $rule) {
            $pids = $rule->point_ids ? array_values(array_filter(array_map('intval', $rule->point_ids), fn ($id) => $points->has($id))) : $points->keys()->all();
            $elements = array_values(array_unique(array_map('intval', (array) $rule->element_ids)));
            if (! $pids || ! $elements) {
                continue;
            }
            foreach ((array) $rule->times as $time) {
                if (! preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', trim((string) $time), $m)) {
                    continue;
                }
                foreach ([$from->copy()->startOfDay(), $from->copy()->startOfDay()->addDay()] as $day) {
                    $due = $day->copy()->setTime((int) $m[1], (int) $m[2]);
                    if ($due->lt($from) || $due->gte($to)) {
                        continue;
                    }
                    if ($rule->weekdays && ! in_array($due->dayOfWeekIso, array_map('intval', $rule->weekdays), true)) {
                        continue;
                    }
                    foreach ($pids as $pid) {
                        $key = $pid . '|' . $due->format('Y-m-d H:i');
                        $want[$key] = array_values(array_unique(array_merge($want[$key] ?? [], $elements)));
                    }
                }
            }
        }

        $n = 0;
        DB::transaction(function () use ($plan, $shiftDate, $shift, $from, $to, $want, &$n) {
            $existing = ControlSample::where('control_plan_id', $plan->id)->where('due_at', '>=', $from)->where('due_at', '<', $to)->get()
                ->keyBy(fn ($r) => $r->point_id . '|' . $r->due_at->format('Y-m-d H:i'));
            foreach ($want as $key => $elements) {
                sort($elements);
                [$pid, $due] = explode('|', $key);
                $row = $existing->get($key);
                if (! $row) {
                    ControlSample::create([
                        'control_plan_id' => $plan->id, 'point_id' => (int) $pid, 'due_at' => Carbon::parse($due),
                        'shift_date' => $shiftDate->toDateString(), 'lab_shift_id' => $shift?->id,
                        'element_ids' => $elements, 'status' => 'expected',
                    ]);
                    $n++;
                } elseif ($row->status === 'expected' && $row->element_ids !== $elements) {
                    $row->forceFill(['element_ids' => $elements])->save();
                    $n++;
                }
            }
            // Rejadan olib tashlangan (hali kelmagan) — o'chiriladi
            foreach ($existing as $key => $row) {
                if (! isset($want[$key]) && $row->status === 'expected') {
                    if (class_exists(\App\Services\Ciphers\CipherModes::class)) { // [P54] oldindan berilgan shifr — bekor
                        \App\Services\Ciphers\CipherModes::release($row);
                    }
                    $row->delete();
                    $n++;
                }
            }
        });

        return $n;
    }

    /** Barcha faol rejalar: joriy smena va keyingi soat ichida boshlanadigan smena */
    public function generateCurrent(?Carbon $now = null): int
    {
        $now = $now ?? now();
        $n = 0;
        $targets = [self::shiftAt($now), self::shiftAt($now->copy()->addHour())];
        foreach (ControlPlan::where('is_active', true)->get() as $plan) {
            $done = [];
            foreach ($targets as [$d, $s]) {
                $k = $d->toDateString() . '|' . ($s?->id ?? 0);
                if (! isset($done[$k])) {
                    $n += $this->generate($plan, $d, $s);
                    $done[$k] = true;
                }
            }
        }

        return $n;
    }

    /** Smenasi tugagan, kelmagan namunalar — «kelmadi» */
    public function closeMissed(?Carbon $now = null): int
    {
        $now = $now ?? now();
        $n = 0;
        $shifts = Schema::hasTable('lab_shifts') ? LabShift::all()->keyBy('id') : collect();
        ControlSample::where('status', 'expected')->where('due_at', '<', $now->copy()->subHour())
            ->orderBy('id')->chunkById(500, function ($rows) use ($now, $shifts, &$n) {
                foreach ($rows as $r) {
                    [, $end] = self::window(Carbon::parse($r->shift_date), $r->lab_shift_id ? $shifts->get($r->lab_shift_id) : null);
                    if ($end->lte($now)) {
                        $r->forceFill(['status' => 'missed'])->save();
                        $n++;
                    }
                }
            });

        return $n;
    }

    /* ------------------------------------------------------------------ ko'rinish */

    public function board(ControlPlan $plan, Carbon $shiftDate, ?LabShift $shift): array
    {
        $this->generate($plan, $shiftDate, $shift);
        [$from, $to] = self::window($shiftDate, $shift);
        $now = now();
        $rows = ControlSample::with('point:id,code,name,sort_order')->where('control_plan_id', $plan->id)
            ->where('due_at', '>=', $from)->where('due_at', '<', $to)->orderBy('due_at')->get()
            ->sortBy(fn ($r) => sprintf('%s|%06d|%06d', $r->due_at->format('YmdHi'), $r->point?->sort_order ?? 0, $r->point_id))->values();
        $sampleCodes = Sample::whereIn('id', $rows->pluck('sample_id')->filter()->all() ?: [0])->pluck('code', 'id');
        $elementIds = $rows->flatMap(fn ($r) => (array) $r->element_ids)->unique()->values()->all();
        $elements = Element::whereIn('id', $elementIds ?: [0])->get(['id', 'symbol'])->pluck('symbol', 'id');
        $late = max(0, (int) $plan->late_minutes);

        $slots = [];
        $counts = ['expected' => 0, 'late' => 0, 'received' => 0, 'missed' => 0, 'skipped' => 0];
        foreach ($rows as $r) {
            $isLate = $r->status === 'expected' && $now->gt($r->due_at->copy()->addMinutes($late));
            $counts[$r->status] = ($counts[$r->status] ?? 0) + 1;
            if ($isLate) {
                $counts['late']++;
            }
            $key = $r->due_at->format('Y-m-d H:i');
            $slots[$key] ??= ['due_at' => $key, 'time' => $r->due_at->format('H:i'), 'items' => []];
            $slots[$key]['items'][] = [
                'id' => (int) $r->id, 'point' => $r->point?->code, 'point_name' => $r->point?->name,
                'status' => $r->status, 'late' => $isLate,
                'elements' => array_values(array_filter(array_map(fn ($id) => $elements[$id] ?? null, (array) $r->element_ids))),
                'sample_id' => $r->sample_id, 'sample_code' => $r->sample_id ? ($sampleCodes[$r->sample_id] ?? null) : null,
                'received_at' => $r->received_at?->format('H:i'), 'skip_reason' => $r->skip_reason,
                'cipher' => $r->getAttribute('cipher_code'), // [P54] oldindan berilgan shifr (skaner bilan belgilash)
            ];
        }
        $sheets = DB::table('control_shift_sheets as c')->join('worksheets as w', 'w.id', '=', 'c.worksheet_id')
            ->where('c.control_plan_id', $plan->id)->where('c.shift_date', $shiftDate->toDateString())
            ->where(fn ($q) => $shift ? $q->where('c.lab_shift_id', $shift->id) : $q->whereNull('c.lab_shift_id'))
            ->whereNull('w.deleted_at')->orderBy('c.seq')
            ->get(['w.id', 'w.number', 'w.status', 'c.seq'])
            ->map(fn ($w) => ['id' => (int) $w->id, 'number' => $w->number, 'status' => $w->status, 'seq' => (int) $w->seq])->values();

        return [
            'window' => ['from' => $from->format('Y-m-d H:i'), 'to' => $to->format('Y-m-d H:i')],
            'shift' => $shift ? ['id' => (int) $shift->id, 'name' => $shift->name] : null,
            'shift_date' => $shiftDate->toDateString(),
            'slots' => array_values($slots),
            'counts' => $counts,
            'sheets' => $sheets,
        ];
    }

    /* ------------------------------------------------------------------ qabul / o'tkazish */

    /**
     * @param  int[]  $ids  control_samples id
     * @return Sample[]
     */
    public function receive(ControlPlan $plan, array $ids, User $user, ?Carbon $at = null): array
    {
        $at = $at ?? now();
        $rows = ControlSample::with('point')->where('control_plan_id', $plan->id)->whereIn('id', $ids ?: [0])
            ->where('status', 'expected')->orderBy('due_at')->orderBy('id')->get();
        if ($rows->isEmpty()) {
            throw ValidationException::withMessages(['ids' => ['Qabul qilinadigan kutilayotgan namuna yo\'q']]);
        }
        $deptName = $plan->customer_department_id ? DB::table('customer_departments')->where('id', $plan->customer_department_id)->value('name') : null;
        $units = Element::whereIn('id', $rows->flatMap(fn ($r) => (array) $r->element_ids)->unique()->all() ?: [0])->pluck('default_unit', 'id');
        $matter = $plan->sample_state_id && Schema::hasTable('sample_states')
            ? (DB::table('sample_states')->where('id', $plan->sample_state_id)->value('matter') ?: $plan->state_of_matter)
            : $plan->state_of_matter;

        $created = [];
        DB::transaction(function () use ($plan, $rows, $user, $at, $deptName, $units, $matter, &$created) {
            $modes = class_exists(\App\Services\Ciphers\CipherModes::class) ? app(\App\Services\Ciphers\CipherModes::class) : null; // [P54]
            foreach ($rows as $r) {
                $cipher = $modes?->forReceive($plan, $r); // [P54] jadval / avtomatik rejim: namuna shifri
                $sample = Sample::create([
                    'code'                 => $this->requests->nextSampleCode(),
                    'sample_number'        => $r->point?->code,
                    'source_document'      => "Nazorat rejasi {$plan->code} · {$r->due_at->format('d.m H:i')}",
                    'source_division'      => $deptName,
                    'registering_lab_id'   => $plan->laboratory_id ?: $user->laboratory_id,
                    'registering_group_id' => $user->laboratory_group_id,
                    'assigned_group_id'    => $plan->laboratory_group_id,
                    'state_of_matter'      => in_array($matter, ['liquid', 'solid'], true) ? $matter : 'liquid',
                    'status'               => $plan->laboratory_group_id ? 'assigned' : 'registered',
                    'period_month'         => $at->format('Y-m'),
                    'registered_by'        => $user->id,
                    'registered_at'        => $at,
                    'assigned_at'          => $plan->laboratory_group_id ? $at : null,
                ] + (Schema::hasColumn('samples', 'sample_type_id') ? [
                    'sample_type_id' => $plan->sample_type_id, 'sample_state_id' => $plan->sample_state_id,
                ] : []));
                SampleIntake::apply($sample, array_filter([
                    'customer_department_id' => $plan->customer_department_id,
                    'customer_code'          => $cipher ?: $r->point?->code,
                    'received_by'            => $user->id,
                ], fn ($v) => $v !== null));
                if (! empty($plan->is_confidential) && class_exists(\App\Services\Ciphers\Ciphers::class)) { // [P53] maxfiy reja
                    \App\Services\Ciphers\Ciphers::markConfidential($sample, null, true);
                }
                foreach ((array) $r->element_ids as $eid) {
                    $sample->sampleElements()->create(['element_id' => (int) $eid, 'result_unit' => $units[$eid] ?? null, 'status' => 'pending']);
                }
                $r->forceFill(['status' => 'received', 'received_at' => $at, 'received_by' => $user->id, 'sample_id' => $sample->id])->save();
                $created[] = $sample;
            }
        });

        // Varaqqa qo'shishdagi xato qabulni bekor qilmaydi — proba bor, varaqqa qo'lda qo'shsa bo'ladi
        try {
            $this->toShiftSheets($plan, $rows->first(), $created, $user);
        } catch (\Throwable $e) {
            report($e);
        }

        return $created;
    }

    public function skip(ControlPlan $plan, array $ids, string $reason, User $user): int
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 3) {
            throw ValidationException::withMessages(['reason' => ['Sababni yozing (kamida 3 belgi)']]);
        }

        return ControlSample::where('control_plan_id', $plan->id)->whereIn('id', $ids ?: [0])->whereIn('status', ['expected', 'missed'])
            ->update(['status' => 'skipped', 'skip_reason' => mb_substr($reason, 0, 191), 'received_by' => $user->id, 'updated_at' => now()]);
    }

    /** O'tkazilgan yoki «kelmadi» deb belgilangan namunani qaytadan kutilayotganga */
    public function restore(ControlPlan $plan, array $ids): int
    {
        return ControlSample::where('control_plan_id', $plan->id)->whereIn('id', $ids ?: [0])->whereIn('status', ['skipped', 'missed'])
            ->update(['status' => 'expected', 'skip_reason' => null, 'received_by' => null, 'updated_at' => now()]);
    }

    /**
     * Smenalik ishchi varaq: rejada shablon bo'lsa — qabul qilingan probalar smena varag'iga qo'shiladi.
     * Shablonning elementlari yo'q proba (masalan, faqat Ag) varaqqa qo'shilmaydi — u alohida varaqda ishlanadi.
     */
    private function toShiftSheets(ControlPlan $plan, ControlSample $ref, array $samples, User $user): void
    {
        if (! $plan->worksheet_template_id || ! $samples || ! Schema::hasTable('control_shift_sheets')) {
            return;
        }
        $template = WorksheetTemplate::where('is_active', true)->find($plan->worksheet_template_id);
        if (! $template) {
            return;
        }
        $elements = $template->resultElementIds();
        $parallels = max(1, min(WorksheetService::MAX_PARALLELS, (int) $template->default_rows ?: 1));
        $max = $template->max_samples ? min(WorksheetService::MAX_SAMPLES, (int) $template->max_samples) : WorksheetService::MAX_SAMPLES;
        $maxRows = intdiv(WorksheetService::MAX_ROWS, $parallels);
        $cap = max(1, min($max, $maxRows));

        $items = [];
        foreach ($samples as $s) {
            $has = ! $elements || $s->sampleElements()->whereIn('element_id', $elements)->exists();
            if ($has) {
                $items[] = ['sample' => $s, 'parallels' => $parallels];
            }
        }
        $shiftDate = $ref->shift_date->toDateString();
        while ($items) {
            $last = DB::table('control_shift_sheets as c')->join('worksheets as w', 'w.id', '=', 'c.worksheet_id')
                ->where('c.control_plan_id', $plan->id)->where('c.shift_date', $shiftDate)
                ->where(fn ($q) => $ref->lab_shift_id ? $q->where('c.lab_shift_id', $ref->lab_shift_id) : $q->whereNull('c.lab_shift_id'))
                ->whereNull('w.deleted_at')->orderByDesc('c.seq')->first(['w.id', 'w.status', 'c.seq']);
            $sheet = $last && $last->status === 'draft' ? Worksheet::find($last->id) : null; // faqat qoralama varaqqa qo'shiladi
            $free = $sheet ? $cap - $sheet->members()->count() : 0;
            if ($sheet && $free > 0) {
                $this->worksheets->addSamples($sheet, array_splice($items, 0, $free), $user);
                continue;
            }
            $chunk = array_splice($items, 0, $cap);
            $ws = $this->worksheets->create($template, $chunk, $user, $shiftDate);
            DB::table('control_shift_sheets')->insert([
                'control_plan_id' => $plan->id, 'shift_date' => $shiftDate, 'lab_shift_id' => $ref->lab_shift_id,
                'worksheet_id' => $ws->id, 'seq' => ($last->seq ?? 0) + 1, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }
}
