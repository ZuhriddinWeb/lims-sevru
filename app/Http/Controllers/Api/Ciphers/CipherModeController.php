<?php

namespace App\Http\Controllers\Api\Ciphers;

use App\Http\Controllers\Concerns\LogsActivity;
use App\Http\Controllers\Controller;
use App\Services\Ciphers\CipherModes;
use App\Services\Ciphers\Ciphers;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

/**
 * [Paket 54] Shifr berish rejimlari.
 *   Laboratoriya: /api/ciphers/modes (umumiy va bo'lim rejimi), /api/ciphers/prepare (hozir tayyorlash).
 *   Bo'lim (portal devori ichida): /api/portal/ciphers — kunlik shifrlar, yorliqlar.
 */
class CipherModeController extends Controller
{
    use LogsActivity;

    private const VIEW = ['portal.ciphers', 'kiosk.use', 'ciphers.print', 'ciphers.manage'];

    public function __construct(private CipherModes $modes, private Ciphers $ciphers)
    {
    }

    private function guard(Request $request): array
    {
        abort_unless(CipherModes::ready(), 409, 'Avval: php artisan migrate');
        $u = $request->user();
        $ok = $u->isAdmin() || collect(self::VIEW)->contains(fn ($p) => $u->hasPermission($p));
        abort_unless($ok, 403, "Shifrlarni ko'rish huquqi yo'q");

        return $this->modes->departmentIdsFor($u);
    }

    /* ------------------------------------------------------------------ bo'lim sahifasi */

    public function day(Request $request)
    {
        $ids = $this->guard($request);
        $data = $request->validate(['department_id' => ['nullable', 'integer'], 'date' => ['nullable', 'date']]);
        $conf = Schema::hasColumn('customer_departments', 'is_confidential');
        $deps = DB::table('customer_departments')->whereIn('id', $ids ?: [0])->orderBy('name')
            ->get(array_merge(['id', 'code', 'name'], $conf ? ['is_confidential'] : [], Schema::hasColumn('customer_departments', 'cipher_mode') ? ['cipher_mode'] : []))
            ->map(fn ($d) => [
                'id' => (int) $d->id, 'code' => $d->code, 'name' => $d->name, 'confidential' => (bool) ($d->is_confidential ?? false),
                'mode' => $this->modes->modeFor((int) $d->id),
            ])->values();
        $depId = (int) ($data['department_id'] ?? 0);
        if (! $deps->contains('id', $depId)) {
            $depId = (int) ($deps->firstWhere('mode', '!=', 'manual')['id'] ?? $deps->first()['id'] ?? 0);
        }
        $date = Carbon::parse($data['date'] ?? now()->toDateString())->startOfDay();

        return response()->json([
            'departments' => $deps,
            'department_id' => $depId ?: null,
            'date' => $date->toDateString(),
            'slots' => $depId ? $this->modes->day($depId, $date, $this->modes->seesLabels($request->user())) : [],
            'settings' => $this->ciphers->settings(),
        ]);
    }

    private function codesFrom(Request $request): array
    {
        $raw = $request->input('codes');
        $codes = is_array($raw) ? $raw : explode(',', (string) $raw);
        $codes = array_values(array_unique(array_filter(array_map(fn ($c) => trim((string) $c), $codes))));
        abort_if(! $codes || count($codes) > 500, 422, 'Shifrlar tanlanmagan');

        return $codes;
    }

    public function labels(Request $request)
    {
        $ids = $this->guard($request);

        return response()->json(['settings' => $this->ciphers->settings(), 'labels' => $this->modes->labels($this->codesFrom($request), $ids)]);
    }

    public function printed(Request $request)
    {
        $ids = $this->guard($request);
        $n = DB::table('cipher_codes')->whereIn('code', $this->codesFrom($request))->whereIn('customer_department_id', $ids ?: [0])->increment('print_count');

        return response()->json(['printed' => $n]);
    }

    /* ------------------------------------------------------------------ laboratoriya: rejimlar */

    public function modes(Request $request)
    {
        abort_unless(CipherModes::ready(), 409, 'Avval: php artisan migrate');
        $s = $this->ciphers->settings();
        $plans = DB::table('control_plans')->where('is_active', true)->whereNotNull('customer_department_id')
            ->get(['id', 'code', 'customer_department_id'])->groupBy('customer_department_id');

        return response()->json([
            'mode' => $s['mode'], 'days_ahead' => $s['days_ahead'],
            'departments' => DB::table('customer_departments')->whereNull('deleted_at')->where('is_active', true)->orderBy('name')
                ->get(['id', 'code', 'name', 'cipher_mode'])->map(fn ($d) => [
                    'id' => (int) $d->id, 'code' => $d->code, 'name' => $d->name,
                    'mode' => in_array($d->cipher_mode, Ciphers::MODES, true) ? $d->cipher_mode : null,
                    'plans' => ($plans[$d->id] ?? collect())->pluck('code')->values(),
                ])->values(),
        ]);
    }

    public function saveModes(Request $request)
    {
        abort_unless(CipherModes::ready(), 409, 'Avval: php artisan migrate');
        $data = $request->validate([
            'mode' => ['required', Rule::in(Ciphers::MODES)],
            'days_ahead' => ['required', 'integer', 'min:0', 'max:7'],
            'departments' => ['array'],
            'departments.*' => ['nullable', Rule::in(Ciphers::MODES)],
        ]);
        DB::transaction(function () use ($data, $request) {
            $this->ciphers->saveSettings(['mode' => $data['mode'], 'days_ahead' => $data['days_ahead']] + $this->ciphers->settings(), $request->user());
            foreach ($data['departments'] ?? [] as $id => $mode) {
                DB::table('customer_departments')->where('id', (int) $id)->update(['cipher_mode' => $mode ?: null]);
            }
        });
        $this->logActivity('updated', null, $data, 'Shifr berish rejimi yangilandi');

        return $this->modes($request);
    }

    /** Hozir tayyorlash (jadval rejimi) — soatlik vazifani kutmasdan */
    public function prepare(Request $request)
    {
        abort_unless(CipherModes::ready(), 409, 'Avval: php artisan migrate');
        $data = $request->validate(['date' => ['nullable', 'date']]);
        $r = isset($data['date'])
            ? ['issued' => $this->modes->prepare(Carbon::parse($data['date'])), 'voided' => $this->modes->voidStale()]
            : $this->modes->prepareAhead();
        $this->logActivity('created', null, $r, "Shifrlar oldindan tayyorlandi: {$r['issued']} ta");

        return response()->json($r);
    }
}
