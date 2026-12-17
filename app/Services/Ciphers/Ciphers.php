<?php

namespace App\Services\Ciphers;

use App\Models\AppSetting;
use App\Models\Sample;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * [Paket 53] Shifrlar va yorliqlar.
 *  - Smena shifr varag'i: bo'lim uchun oldindan N ta kod (S261214-001 …) chop etiladi; agent namunaga yopishtiradi.
 *  - Namuna qabul qilinganda bo'lim shifri shu kodlardan biri bo'lsa — kod «ishlatilgan» bo'ladi va namunaga bog'lanadi;
 *    qayta ishlatib bo'lmaydi (ikkinchi marta kelsa — qabulda ogohlantirish).
 *  - Yorliq o'lchami va varaqdagi katakchalar — sozlama (A4 yoki termo-printer uchun bir xil sahifa).
 */
class Ciphers
{
    public const KEY = 'ciphers.labels';

    /** Shu so'rovda qabulda chiqqan ogohlantirishlar (ishlatilgan / bekor qilingan shifr) */
    public static array $warnings = [];

    public const DEFAULTS = [
        'page'      => 'A4',   // A4 | label (termo-printer: sahifa = bitta yorliq)
        'cols'      => 4,
        'rows'      => 10,
        'label_w'   => 48,     // mm
        'label_h'   => 25,     // mm
        'margin'    => 8,      // mm, varaq chetidan
        'gap'       => 2,      // mm, katakchalar orasida
        'show_qr'   => true,
        'prefix'    => 'S',
        'max_batch' => 200,
        'mode'      => 'manual', // [P54] manual | schedule | auto — bo'limda alohida tanlanmagan bo'lsa
        'days_ahead' => 1,       // [P54] jadval rejimi: necha kun oldindan tayyorlanadi
    ];

    /** [P54] Shifr berish rejimlari */
    public const MODES = ['manual', 'schedule', 'auto'];

    private const LIMITS = ['cols' => [1, 8], 'rows' => [1, 30], 'label_w' => [20, 200], 'label_h' => [10, 150], 'margin' => [0, 30], 'gap' => [0, 20], 'max_batch' => [10, 1000], 'days_ahead' => [0, 7]];

    public static function ready(): bool
    {
        return Schema::hasTable('cipher_codes');
    }

    public function settings(): array
    {
        $stored = [];
        try {
            if (Schema::hasTable('app_settings')) {
                $raw = AppSetting::where('key', self::KEY)->value('value');
                $stored = is_string($raw) ? (json_decode($raw, true) ?: []) : [];
            }
        } catch (Throwable $e) {
            report($e);
        }

        return self::clean($stored);
    }

    public static function clean(array $v): array
    {
        $out = self::DEFAULTS;
        foreach (self::LIMITS as $k => [$min, $max]) {
            if (isset($v[$k]) && is_numeric($v[$k])) {
                $out[$k] = max($min, min($max, round((float) $v[$k], 1)));
                if (in_array($k, ['cols', 'rows', 'max_batch', 'days_ahead'], true)) {
                    $out[$k] = (int) $out[$k];
                }
            }
        }
        if (in_array($v['page'] ?? null, ['A4', 'label'], true)) {
            $out['page'] = $v['page'];
        }
        if (in_array($v['mode'] ?? null, self::MODES, true)) {
            $out['mode'] = $v['mode'];
        }
        if (array_key_exists('show_qr', $v)) {
            $out['show_qr'] = (bool) filter_var($v['show_qr'], FILTER_VALIDATE_BOOLEAN);
        }
        if (isset($v['prefix']) && preg_match('/^[A-Za-z]{1,4}$/', (string) $v['prefix'])) {
            $out['prefix'] = strtoupper($v['prefix']);
        }

        return $out;
    }

    public function saveSettings(array $v, User $user): array
    {
        $clean = self::clean($v + $this->settings()); // [P54] berilmagan kalitlar (rejim) saqlanib qoladi
        AppSetting::updateOrCreate(['key' => self::KEY], ['value' => json_encode($clean), 'updated_by' => $user->id]);

        return $clean;
    }

    /** Smena shifr varag'i: yangi kodlar */
    public function createBatch(array $d, User $user): int
    {
        $s = $this->settings();
        $qty = (int) $d['quantity'];
        if ($qty < 1 || $qty > $s['max_batch']) {
            throw ValidationException::withMessages(['quantity' => ["1 dan {$s['max_batch']} gacha"]]);
        }
        $date = \Carbon\Carbon::parse($d['shift_date']);
        $base = $s['prefix'] . $date->format('ymd') . '-';

        return DB::transaction(function () use ($d, $qty, $user, $base, $date) {
            $batchId = DB::table('cipher_batches')->insertGetId([
                'customer_department_id' => $d['customer_department_id'] ?? null, 'department_route_id' => $d['department_route_id'] ?? null,
                'shift_date' => $date->toDateString(), 'lab_shift_id' => $d['lab_shift_id'] ?? null, 'quantity' => $qty,
                'notes' => $d['notes'] ?? null, 'created_by' => $user->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $last = 0;
            foreach (DB::table('cipher_codes')->where('code', 'like', $base . '%')->lockForUpdate()->pluck('code') as $c) {
                $tail = substr($c, strlen($base));
                if (ctype_digit($tail)) {
                    $last = max($last, (int) $tail);
                }
            }
            $rows = [];
            for ($i = 1; $i <= $qty; $i++) {
                $rows[] = [
                    'code' => $base . str_pad((string) ($last + $i), 3, '0', STR_PAD_LEFT), 'cipher_batch_id' => $batchId,
                    'customer_department_id' => $d['customer_department_id'] ?? null, 'status' => 'free',
                    'created_at' => now(), 'updated_at' => now(),
                ];
            }
            foreach (array_chunk($rows, 200) as $chunk) {
                DB::table('cipher_codes')->insert($chunk);
            }

            return (int) $batchId;
        });
    }

    /**
     * Namuna qabul qilinganda: bo'lim shifri oldindan chop etilgan kod bo'lsa — uni ishlatilgan qilish.
     * @return string|null ogohlantirish (kod boshqa namunada ishlatilgan / bekor qilingan)
     */
    public static function consume(Sample $sample, ?string $code): ?string
    {
        $code = trim((string) $code);
        if ($code === '' || ! self::ready()) {
            return null;
        }
        $row = DB::table('cipher_codes')->where('code', $code)->first();
        if (! $row) {
            return null; // bo'limning o'z shifri — tizim kodi emas
        }
        if ($row->status === 'used' && (int) $row->sample_id !== (int) $sample->id) {
            return "Shifr {$code} avval boshqa namunada ishlatilgan";
        }
        if ($row->status === 'void') {
            return "Shifr {$code} bekor qilingan";
        }
        DB::table('cipher_codes')->where('id', $row->id)->where('status', 'free')
            ->update(['status' => 'used', 'sample_id' => $sample->id, 'used_at' => now(), 'updated_at' => now()]);

        return null;
    }

    /** Maxfiy bo'limdan kelgan namunani maxfiy qilish */
    public static function markConfidential(Sample $sample, ?int $departmentId = null, bool $force = false): void
    {
        if (! Confidential::ready()) {
            return;
        }
        $depId = $departmentId ?? ($sample->customer_department_id ? (int) $sample->customer_department_id : null);
        $conf = $force || ($depId && Schema::hasColumn('customer_departments', 'is_confidential')
            && (bool) DB::table('customer_departments')->where('id', $depId)->value('is_confidential'));
        if ($conf && ! $sample->is_confidential) {
            $sample->forceFill(['is_confidential' => true])->saveQuietly();
        }
    }

    public function lookup(string $code): ?array
    {
        $code = trim($code);
        $row = self::ready() ? DB::table('cipher_codes')->where('code', $code)->first() : null;
        $sample = $row && $row->sample_id
            ? Sample::find($row->sample_id)
            : Sample::where('code', $code)->orWhere('customer_code', $code)->orderByDesc('id')->first();
        if (! $row && ! $sample) {
            return null;
        }

        return [
            'cipher' => $row ? ['code' => $row->code, 'status' => $row->status, 'used_at' => $row->used_at, 'batch_id' => (int) $row->cipher_batch_id] : null,
            'sample' => $sample ? ['id' => (int) $sample->id, 'code' => $sample->code, 'status' => $sample->status] : null,
        ];
    }

    /** Yorliq uchun namunalar (maxfiylik hisobga olinadi) */
    public function sampleLabels(array $ids): array
    {
        return Sample::with(['sampleElements.element:id,symbol', 'sampleType:id,name_uz,name_ru,name_en'])
            ->whereIn('id', $ids ?: [0])->orderBy('id')->get()
            ->map(function (Sample $s) {
                $hide = Confidential::hides($s);

                return [
                    'id' => (int) $s->id, 'code' => $s->code,
                    'number' => $hide ? null : $s->sample_number,
                    'customer_code' => $hide ? null : $s->customer_code,
                    'type' => $s->sampleType?->only(['name_uz', 'name_ru', 'name_en']),
                    'elements' => $s->sampleElements->map(fn ($se) => $se->element?->symbol)->filter()->values(),
                    'date' => $s->registered_at?->format('d.m.Y H:i'),
                    'confidential' => (bool) ($s->getAttributes()['is_confidential'] ?? false),
                ];
            })->values()->all();
    }
}
