<?php

namespace App\Services\ReceivePoints;

use App\Models\ReceivePoint;
use App\Models\SampleRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * [Paket 49] Qabul nuqtalari:
 *  - guruhning sukut bo'yicha nuqtasi (guruh ulangan faol nuqtalardan birinchisi);
 *  - buyurtma yuborilganda nuqta avtomatik qo'yiladi (bo'sh bo'lsa);
 *  - buyurtmani sabab bilan boshqa nuqtaga uzatish (tarix saqlanadi).
 */
class ReceivePoints
{
    private static ?bool $ready = null;

    /** Migratsiya bajarilganmi (kod migratsiyadan oldin kelsa — hech narsa buzilmasin) */
    public static function ready(): bool
    {
        return self::$ready ??= Schema::hasTable('receive_points') && Schema::hasColumn('sample_requests', 'receive_point_id');
    }

    /** Testlar va migratsiyadan keyin keshni tozalash */
    public static function flush(): void
    {
        self::$ready = null;
    }

    public static function defaultForGroup(?int $groupId): ?int
    {
        if (! $groupId || ! self::ready()) {
            return null;
        }
        $id = DB::table('receive_point_groups')
            ->join('receive_points', 'receive_points.id', '=', 'receive_point_groups.receive_point_id')
            ->where('receive_point_groups.laboratory_group_id', $groupId)
            ->where('receive_points.is_active', true)
            ->orderBy('receive_point_groups.sort_order')->orderBy('receive_points.sort_order')->orderBy('receive_points.id')
            ->value('receive_points.id');

        return $id ? (int) $id : null;
    }

    /** Buyurtma yuborilayotganda: nuqta bo'sh bo'lsa — guruhning sukut nuqtasi */
    public static function fillDefault(SampleRequest $r): void
    {
        if (! self::ready() || $r->getAttribute('receive_point_id')) {
            return;
        }
        $p = self::defaultForGroup($r->laboratory_group_id ? (int) $r->laboratory_group_id : null);
        if ($p) {
            $r->forceFill(['receive_point_id' => $p]);
        }
    }

    public static function brief(?int $id): ?array
    {
        if (! $id || ! self::ready()) {
            return null;
        }
        return ReceivePoint::find($id)?->brief();
    }

    /** Xodimning ish joyi (nuqtasi) — faqat migratsiyadan keyin */
    public static function userPoint(?User $u): ?int
    {
        if (! $u || ! self::ready()) {
            return null;
        }
        $p = $u->getAttribute('receive_point_id');

        return $p ? (int) $p : null;
    }

    /** Buyurtmani boshqa nuqtaga uzatish */
    public static function move(SampleRequest $r, int $toPointId, string $reason, User $user): void
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 3) {
            throw ValidationException::withMessages(['reason' => ['Sababni yozing (kamida 3 belgi)']]);
        }
        $to = ReceivePoint::where('is_active', true)->find($toPointId);
        if (! $to) {
            throw ValidationException::withMessages(['receive_point_id' => ["Qabul nuqtasi topilmadi yoki nofaol"]]);
        }
        $from = $r->getAttribute('receive_point_id') ? (int) $r->receive_point_id : null;
        if ($from === (int) $to->id) {
            throw ValidationException::withMessages(['receive_point_id' => ['Buyurtma allaqachon shu nuqtada']]);
        }
        DB::transaction(function () use ($r, $to, $from, $reason, $user) {
            $r->forceFill(['receive_point_id' => $to->id, 'updated_by' => $user->id])->save();
            DB::table('receive_point_moves')->insert([
                'sample_request_id' => $r->id, 'from_point_id' => $from, 'to_point_id' => $to->id,
                'reason' => mb_substr($reason, 0, 500), 'user_id' => $user->id, 'created_at' => now(),
            ]);
        });
    }

    /** Uzatish tarixi — eng yangisi birinchi */
    public static function moves(int $requestId): array
    {
        if (! self::ready()) {
            return [];
        }

        return DB::table('receive_point_moves as m')
            ->leftJoin('users as u', 'u.id', '=', 'm.user_id')
            ->where('m.sample_request_id', $requestId)
            ->orderByDesc('m.id')
            ->get(['m.id', 'm.from_point_id', 'm.to_point_id', 'm.reason', 'm.created_at', 'u.name as user_name'])
            ->map(fn ($m) => [
                'id' => (int) $m->id,
                'from' => self::brief($m->from_point_id ? (int) $m->from_point_id : null),
                'to' => self::brief((int) $m->to_point_id),
                'reason' => $m->reason,
                'user' => $m->user_name,
                'at' => $m->created_at ? substr((string) $m->created_at, 0, 16) : null,
            ])->values()->all();
    }

    /** Faol nuqtalar (filtr va uzatish uchun) */
    public static function options(): array
    {
        if (! self::ready()) {
            return [];
        }

        return ReceivePoint::with('groups:id')->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get()
            ->map(fn (ReceivePoint $p) => $p->brief() + ['group_ids' => $p->groups->pluck('id')->map(fn ($v) => (int) $v)->values()->all()])
            ->values()->all();
    }
}
