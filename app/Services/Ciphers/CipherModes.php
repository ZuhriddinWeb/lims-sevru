<?php

namespace App\Services\Ciphers;

use App\Models\ControlPlan;
use App\Models\ControlSample;
use App\Models\Element;
use App\Models\LabShift;
use App\Models\User;
use App\Services\Control\ControlPlans;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * [Paket 54] Shifr berish rejimlari.
 *
 *  manual   — P53: laboratoriya shifr varag'ini chop etib bo'limga beradi.
 *  schedule — jadval bo'yicha oldindan: nazorat rejasidagi har kutilayotgan namunaga (nuqta × soat) shifr oldindan
 *             beriladi (har soat tekshiriladi, sozlamadagi kun soni oldinga). Bo'lim o'z sahifasida kunlik ro'yxatni
 *             ko'radi va yorliqlarni o'zi chop etadi. Kiosk orqali yuborilgan rejadan tashqari namunalar — avtomatik.
 *  auto     — oldindan hech narsa tayyorlanmaydi: namuna yaratilgan paytda shifr beriladi (kioskda — agent yorlig'ini
 *             darhol chop etadi; rejadan qabulda — laboratoriyada).
 *
 * Shifr — tasodifiy (S261215-K7M4): kod bo'yicha nuqtani yoki tartibni taxmin qilib bo'lmaydi, har kuni yangi.
 * Rejim bo'limda tanlanadi; tanlanmagan bo'lsa — umumiy sozlama (Shifrlar → Yorliq sozlamalari).
 */
class CipherModes
{
    /** O/0, I/1, B/8, S/5, Z/2, G/6, L, Q — chalkashmasligi uchun yo'q */
    private const ALPHABET = 'ACDEFHJKMNPRTUVWXY3479';

    private ?array $settings = null;

    public function __construct(private Ciphers $ciphers)
    {
    }

    public static function ready(): bool
    {
        return Ciphers::ready() && Schema::hasColumn('cipher_codes', 'control_sample_id');
    }

    private function settings(): array
    {
        return $this->settings ??= $this->ciphers->settings();
    }

    public function globalMode(): string
    {
        return $this->ciphers->settings()['mode']; // har safar yangisi (sozlama shu so'rovda o'zgargan bo'lishi mumkin)
    }

    public function modeFor(?int $deptId): string
    {
        if (! self::ready()) {
            return 'manual';
        }
        if ($deptId && Schema::hasColumn('customer_departments', 'cipher_mode')) {
            $m = DB::table('customer_departments')->where('id', $deptId)->value('cipher_mode');
            if (in_array($m, Ciphers::MODES, true)) {
                return $m;
            }
        }

        return $this->globalMode();
    }

    /* ------------------------------------------------------------------ shifr berish */

    private function batchFor(?int $deptId, Carbon $date, string $source): int
    {
        $q = DB::table('cipher_batches')->where('shift_date', $date->toDateString())->where('source', $source)->whereNull('lab_shift_id')
            ->where(fn ($w) => $deptId ? $w->where('customer_department_id', $deptId) : $w->whereNull('customer_department_id'));
        $id = $q->value('id');
        if ($id) {
            return (int) $id;
        }

        return (int) DB::table('cipher_batches')->insertGetId([
            'customer_department_id' => $deptId, 'shift_date' => $date->toDateString(), 'quantity' => 0, 'source' => $source,
            'notes' => $source === 'plan' ? "Jadval bo'yicha" : 'Avtomatik', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function randomTail(int $n = 4): string
    {
        $out = '';
        $max = strlen(self::ALPHABET) - 1;
        for ($i = 0; $i < $n; $i++) {
            $out .= self::ALPHABET[random_int(0, $max)];
        }

        return $out;
    }

    /** Yangi tasodifiy shifr */
    public function issue(?int $deptId, Carbon $date, string $source, ?string $label = null, ?int $controlSampleId = null, ?Carbon $dueAt = null): string
    {
        $batchId = $this->batchFor($deptId, $date, $source);
        $base = $this->settings()['prefix'] . $date->format('ymd') . '-';
        for ($try = 0; $try < 30; $try++) {
            $code = $base . $this->randomTail($try < 20 ? 4 : 5);
            if (DB::table('cipher_codes')->where('code', $code)->exists()) {
                continue;
            }
            try {
                DB::table('cipher_codes')->insert([
                    'code' => $code, 'cipher_batch_id' => $batchId, 'customer_department_id' => $deptId, 'status' => 'free',
                    'control_sample_id' => $controlSampleId, 'label' => $label !== null ? mb_substr($label, 0, 100) : null,
                    'due_at' => $dueAt, 'created_at' => now(), 'updated_at' => now(),
                ]);
            } catch (Throwable $e) {
                continue; // bir vaqtda xuddi shu kod (juda kam) — boshqasi
            }
            DB::table('cipher_batches')->where('id', $batchId)->increment('quantity');

            return $code;
        }
        throw new \RuntimeException("Shifr yaratib bo'lmadi");
    }

    /* ------------------------------------------------------------------ jadval rejimi */

    /** @return ControlPlan[] jadval rejimidagi faol rejalar */
    public function schedulePlans()
    {
        return ControlPlan::where('is_active', true)->whereNotNull('customer_department_id')->orderBy('id')->get()
            ->filter(fn ($p) => $this->modeFor((int) $p->customer_department_id) === 'schedule')->values();
    }

    /**
     * Kun uchun shifrlarni oldindan tayyorlash: rejadan barcha smenalarning kutilayotgan namunalari yaratiladi,
     * shifri yo'qlariga tasodifiy tartibda shifr beriladi. Qayta chaqirish xavfsiz — faqat yetishmaganini to'ldiradi.
     * @return int berilgan shifrlar soni
     */
    public function prepare(Carbon $date, ?array $planIds = null): int
    {
        if (! self::ready()) {
            return 0;
        }
        $date = $date->copy()->startOfDay();
        $this->settings = null; // prefiks — yangi sozlamadan
        $plans = $this->schedulePlans();
        if ($planIds !== null) {
            $plans = $plans->whereIn('id', $planIds)->values();
        }
        if ($plans->isEmpty()) {
            return 0;
        }
        $engine = app(ControlPlans::class);
        $shifts = Schema::hasTable('lab_shifts') ? LabShift::where('is_active', true)->orderBy('sort_order')->orderBy('id')->get() : collect();
        $n = 0;
        foreach ($plans as $plan) {
            foreach ($shifts->isEmpty() ? [null] : $shifts->all() as $shift) {
                $engine->generate($plan, $date->copy(), $shift);
            }
            $rows = ControlSample::with('point:id,code,name')->where('control_plan_id', $plan->id)
                ->whereDate('shift_date', $date->toDateString())->where('status', 'expected')->whereNull('cipher_code')->get()->shuffle();
            foreach ($rows as $r) {
                DB::transaction(function () use ($plan, $r, $date, &$n) {
                    $code = $this->issue((int) $plan->customer_department_id, $date, 'plan', $r->point?->code, (int) $r->id, $r->due_at);
                    $r->forceFill(['cipher_code' => $code])->save();
                    $n++;
                });
            }
        }

        return $n;
    }

    /** Bugun va sozlamadagi kunlar oldinga + eskirgan shifrlarni bekor qilish */
    public function prepareAhead(?Carbon $now = null): array
    {
        $now = $now ?? now();
        $n = 0;
        for ($i = 0; $i <= (int) $this->settings()['days_ahead']; $i++) {
            $n += $this->prepare($now->copy()->addDays($i));
        }

        return ['issued' => $n, 'voided' => $this->voidStale($now)];
    }

    /**
     * Ishlatilmaydigan shifrlar — «bekor»: rejadagi namuna kelmadi, rejadan olib tashlandi yoki o'tkazilganiga bir kun bo'ldi;
     * kioskda berilgan, 3 kun ichida qabul qilinmagan.
     */
    public function voidStale(?Carbon $now = null): int
    {
        if (! self::ready()) {
            return 0;
        }
        $now = $now ?? now();
        $ids = DB::table('cipher_codes as c')->leftJoin('control_samples as s', 's.id', '=', 'c.control_sample_id')
            ->whereNotNull('c.control_sample_id')->where('c.status', 'free')
            ->where(fn ($q) => $q->whereNull('s.id')->orWhere('s.status', 'missed')
                ->orWhere(fn ($q2) => $q2->where('s.status', 'skipped')->where('s.due_at', '<', $now->copy()->subDay())))
            ->pluck('c.id')->all();
        // Kioskdagi avtomatik shifr: buyurtma yuborilmay qolgan yoki 3 kun ichida qabul qilinmagan
        $ids = array_merge($ids, DB::table('cipher_codes as c')->join('cipher_batches as b', 'b.id', '=', 'c.cipher_batch_id')
            ->where('b.source', 'auto')->whereNull('c.control_sample_id')->where('c.status', 'free')
            ->where('c.created_at', '<', $now->copy()->subDays(3))->pluck('c.id')->all());
        $n = 0;
        foreach (array_chunk($ids, 500) as $chunk) {
            $n += DB::table('cipher_codes')->whereIn('id', $chunk)->where('status', 'free')->update(['status' => 'void', 'updated_at' => now()]);
        }

        return $n;
    }

    /** Reja yozuvi o'chirilganda (reja o'zgardi) — uning bo'sh shifri bekor */
    public static function release(ControlSample $row): void
    {
        $code = $row->getAttribute('cipher_code');
        if ($code && self::ready()) {
            DB::table('cipher_codes')->where('code', $code)->where('status', 'free')->update(['status' => 'void', 'updated_at' => now()]);
        }
    }

    /**
     * Rejadan qabul: namuna qaysi shifr bilan yaratiladi.
     *   oldindan berilgan bo'lsa — o'sha (o'tkazilib qayta tiklangan bo'lsa — qayta faollashtiriladi);
     *   jadval yoki avtomatik rejim — hozir beriladi; qo'lda — null (eski tartib: nuqta kodi).
     */
    public function forReceive(ControlPlan $plan, ControlSample $r): ?string
    {
        if (! self::ready()) {
            return null;
        }
        $code = $r->getAttribute('cipher_code');
        if ($code) {
            DB::table('cipher_codes')->where('code', $code)->where('status', 'void')->where('control_sample_id', $r->id)
                ->update(['status' => 'free', 'updated_at' => now()]);

            return $code;
        }
        $deptId = $plan->customer_department_id ? (int) $plan->customer_department_id : null;
        $mode = $this->modeFor($deptId);
        if ($mode === 'manual') {
            return null;
        }
        $code = $this->issue($deptId, Carbon::parse($r->shift_date), $mode === 'schedule' ? 'plan' : 'auto', $r->point?->code, (int) $r->id, $r->due_at);
        $r->forceFill(['cipher_code' => $code])->save();

        return $code;
    }

    /** Kiosk: avtomatik yoki jadval rejimidagi bo'lim — namunaga shu zahoti shifr (agent qo'lda yozmaydi) */
    public function forKiosk(int $deptId, ?string $label): ?string
    {
        return $this->modeFor($deptId) === 'manual' ? null : $this->issue($deptId, now(), 'auto', $label);
    }

    /* ------------------------------------------------------------------ bo'lim ko'rinishi */

    /** Foydalanuvchi ko'ra oladigan bo'limlar: laboratoriya (shifr huquqi) — hammasi; bo'lim xodimi / agent — o'zi biriktirilganlar */
    public function departmentIdsFor(User $u): array
    {
        $all = fn () => DB::table('customer_departments')->whereNull('deleted_at')->where('is_active', true)->pluck('id')->map(fn ($v) => (int) $v)->all();
        if ($u->isAdmin() || $u->hasPermission('ciphers.print') || $u->hasPermission('ciphers.manage')) {
            return $all();
        }
        $users = [(int) $u->id];
        if (Schema::hasTable('agent_substitutes')) {
            $d = now()->toDateString();
            $users = array_merge($users, DB::table('agent_substitutes')->where('substitute_user_id', $u->id)
                ->where('date_from', '<=', $d)->where('date_to', '>=', $d)->pluck('absent_user_id')->map(fn ($v) => (int) $v)->all());
        }

        return Schema::hasTable('customer_department_user')
            ? DB::table('customer_department_user as cu')->join('customer_departments as d', 'd.id', '=', 'cu.customer_department_id')
                ->whereIn('cu.user_id', $users)->whereNull('d.deleted_at')->where('d.is_active', true)
                ->pluck('d.id')->map(fn ($v) => (int) $v)->unique()->values()->all()
            : [];
    }

    /** Nuqta / yo'nalish nomini ko'radimi (bo'lim xodimi — ha; laboratoriyada — faqat manbani ko'rish huquqi bilan) */
    public function seesLabels(User $u): bool
    {
        if ($u->isAdmin() || $u->hasPermission('ciphers.see_source')) {
            return true;
        }

        return ! $u->hasPermission('ciphers.print') && ! $u->hasPermission('ciphers.manage');
    }

    /** Bo'limning kunlik shifrlari (jadval + avtomatik), soat bo'yicha */
    public function day(int $deptId, Carbon $date, bool $withLabels): array
    {
        $rows = DB::table('cipher_codes as c')->join('cipher_batches as b', 'b.id', '=', 'c.cipher_batch_id')
            ->leftJoin('control_samples as s', 's.id', '=', 'c.control_sample_id')
            ->leftJoin('samples as m', 'm.id', '=', 'c.sample_id')
            ->where('c.customer_department_id', $deptId)->where('b.shift_date', $date->toDateString())->whereIn('b.source', ['plan', 'auto'])
            ->get(['c.code', 'c.status', 'c.label', 'c.due_at', 'c.print_count', 'c.created_at', 'b.source', 's.element_ids', 's.status as plan_status', 'm.code as sample_code']);
        $elIds = $rows->flatMap(fn ($r) => (array) json_decode((string) $r->element_ids, true))->unique()->values()->all();
        $symbols = Element::whereIn('id', $elIds ?: [0])->pluck('symbol', 'id');
        $slots = [];
        foreach ($rows->sortBy(fn ($r) => sprintf('%s|%s', $r->source === 'plan' ? '0' . Carbon::parse($r->due_at)->format('YmdHi') : '1' . Carbon::parse($r->created_at)->format('YmdHis'), $r->label)) as $r) {
            $key = $r->source === 'plan' && $r->due_at ? Carbon::parse($r->due_at)->format('H:i') : 'kiosk';
            $slots[$key] ??= ['key' => $key, 'time' => $key === 'kiosk' ? null : $key, 'items' => []];
            $slots[$key]['items'][] = [
                'code' => $r->code, 'status' => $r->status, 'label' => $withLabels ? $r->label : null,
                'due_at' => $r->due_at ? Carbon::parse($r->due_at)->format('Y-m-d H:i') : null,
                'elements' => array_values(array_filter(array_map(fn ($id) => $symbols[$id] ?? null, (array) json_decode((string) $r->element_ids, true)))),
                'printed' => (int) $r->print_count, 'missed' => in_array($r->plan_status, ['missed', 'skipped'], true),
                'sample_code' => $r->sample_code,
            ];
        }

        return array_values($slots);
    }

    /**
     * Yorliqlar: kod, sana-soat, elementlar. Maxfiy bo'limda nuqta nomi yorliqqa chiqmaydi (yorliq laboratoriyaga
     * boradi) — yorliqlar bo'lim ro'yxati tartibida chop etiladi, agent ro'yxatga qarab yopishtiradi.
     */
    public function labels(array $codes, array $allowedDeptIds): array
    {
        $rows = DB::table('cipher_codes as c')->leftJoin('customer_departments as d', 'd.id', '=', 'c.customer_department_id')
            ->leftJoin('control_samples as s', 's.id', '=', 'c.control_sample_id')
            ->whereIn('c.code', $codes ?: ['-'])->whereIn('c.customer_department_id', $allowedDeptIds ?: [0])
            ->get(array_merge(['c.code', 'c.status', 'c.label', 'c.due_at', 'c.created_at', 's.element_ids'],
                Schema::hasColumn('customer_departments', 'is_confidential') ? ['d.is_confidential'] : []))
            ->keyBy('code');
        $symbols = Element::pluck('symbol', 'id');
        $out = [];
        foreach ($codes as $code) { // so'ralgan tartibda
            $r = $rows->get($code);
            if (! $r || $r->status === 'void') {
                continue;
            }
            $when = Carbon::parse($r->due_at ?: $r->created_at);
            $out[] = [
                'code' => $r->code,
                'lines' => array_values(array_filter([
                    implode(', ', array_filter(array_map(fn ($id) => $symbols[$id] ?? null, (array) json_decode((string) $r->element_ids, true)))),
                    trim(($r->is_confidential ?? false) ? $when->format('d.m.Y H:i') : ($r->label ? $r->label . ' · ' : '') . $when->format('d.m.Y H:i')),
                ])),
            ];
        }

        return $out;
    }
}
