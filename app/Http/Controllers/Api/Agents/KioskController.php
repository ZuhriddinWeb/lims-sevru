<?php

namespace App\Http\Controllers\Api\Agents;

use App\Http\Controllers\Concerns\LogsActivity;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Agents\AgentRoutes;
use App\Services\ReceivePoints\ReceivePoints;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * [Paket 50] Kiosk — zavod hududidagi planshet. Agent tabel raqami + PIN bilan kiradi, yo'nalishlarini
 * tanlab, buyurtma yuboradi. Yo'llar portal/kiosk/* — agent buyurtmachi hisobi (portal devori ichida).
 */
class KioskController extends Controller
{
    use LogsActivity;

    private const MAX_TRIES = 5;      // noto'g'ri PIN — 5 marta
    private const LOCK_SECONDS = 300; // keyin 5 daqiqa kutish

    public function __construct(private AgentRoutes $agents)
    {
    }

    public function login(Request $request)
    {
        $data = $request->validate([
            'employee_number' => ['required', 'string', 'max:30'],
            'pin'             => ['required', 'string', 'max:12'],
        ]);
        abort_unless(Schema::hasColumn('users', 'kiosk_pin') && AgentRoutes::ready(), 503, "Kiosk hali o'rnatilmagan");
        $tabel = trim($data['employee_number']);
        $key = 'kiosk-login:' . mb_strtolower($tabel);
        if (RateLimiter::tooManyAttempts($key, self::MAX_TRIES)) {
            $min = (int) ceil(RateLimiter::availableIn($key) / 60);
            throw ValidationException::withMessages(['pin' => ["Ko'p marta noto'g'ri kiritildi. {$min} daqiqadan keyin urinib ko'ring."]]);
        }

        $user = User::where('employee_number', $tabel)->first();
        $ok = $user && $user->is_active && $user->kiosk_pin && Hash::check($data['pin'], $user->kiosk_pin);
        if (! $ok) {
            RateLimiter::hit($key, self::LOCK_SECONDS);
            throw ValidationException::withMessages(['pin' => ["Tabel raqami yoki PIN noto'g'ri"]]);
        }
        if (! $user->hasPermission(AgentRoutes::KIOSK)) {
            throw ValidationException::withMessages(['pin' => ["Sizga kiosk orqali buyurtma berish ruxsat etilmagan"]]);
        }
        RateLimiter::clear($key);

        auth()->guard('web')->login($user);
        $request->session()->regenerate();
        $this->logActivity('login', $user, null, 'Kioskdan kirdi');

        return response()->json($this->context($user));
    }

    private function context(?User $u): array
    {
        abort_unless($u && $u->hasPermission(AgentRoutes::KIOSK), 403, "Kiosk ruxsati yo'q");

        return response()->json([
            'user' => [
                'id' => (int) $u->id, 'name' => $u->name, 'position' => $u->position,
                'employee_number' => $u->employee_number,
                'photo_url' => $u->photo_url ? '/api/portal/kiosk/photo?v=' . substr(md5((string) $u->avatar), 0, 8) : null,
            ],
            'departments' => array_map(fn ($d) => [
                'id' => $d['id'], 'code' => $d['code'], 'name' => $d['name'], 'via' => $d['via'],
                'cipher_auto' => class_exists(\App\Services\Ciphers\CipherModes::class) // [P54] shifr avtomatik beriladi
                    && app(\App\Services\Ciphers\CipherModes::class)->modeFor((int) $d['id']) !== 'manual',
                'routes' => $d['routes']->map(fn ($r) => $this->agents->routePayload($r))->values(),
            ], $this->agents->available($u)),
            'idle_seconds' => 60,
        ])->getData(true);
    }

    public function show(Request $request)
    {
        return response()->json($this->context($request->user()));
    }

    public function submit(Request $request)
    {
        $u = $request->user();
        abort_unless($u && $u->hasPermission(AgentRoutes::KIOSK), 403, "Kiosk ruxsati yo'q");
        $data = $request->validate([
            'department_id'          => ['required', 'integer'],
            'items'                  => ['required', 'array', 'min:1', 'max:60'],
            'items.*.route_id'       => ['required', 'integer'],
            'items.*.customer_code'  => ['nullable', 'string', 'max:64'],
        ]);
        $created = $this->agents->submit($u, (int) $data['department_id'], $data['items']);
        // [P54] avtomatik berilgan shifrlar — kioskda yorliqni darhol chop etish uchun
        $codes = collect($created)->flatMap(fn ($r) => $r->items->pluck('customer_code'))->filter()->values()->all();
        $ciphers = $codes && class_exists(\App\Services\Ciphers\CipherModes::class) && \App\Services\Ciphers\CipherModes::ready()
            ? \Illuminate\Support\Facades\DB::table('cipher_codes')->whereIn('code', $codes)->pluck('code')->values()->all() : [];
        $this->logActivity('created', null, ['requests' => array_map(fn ($r) => $r->number, $created)], 'Kioskdan buyurtma: ' . count($data['items']) . ' ta namuna');

        return response()->json([
            'requests' => array_map(fn ($r) => [
                'id' => (int) $r->id, 'number' => $r->number,
                'items' => $r->items->count(),
                'codes' => $r->items->pluck('customer_code')->filter()->values(),
                'receive_point' => ReceivePoints::brief($r->getAttribute('receive_point_id') ? (int) $r->receive_point_id : null),
            ], $created),
            'ciphers' => $ciphers,
        ]);
    }

    /** O'z fotosi (portal devori /api/users/* ni yopadi) */
    public function photo(Request $request)
    {
        $path = $request->user()?->avatar;
        abort_unless($path && str_starts_with($path, 'user-photos/') && Storage::disk('local')->exists($path), 404);

        return response()->file(Storage::disk('local')->path($path), ['Cache-Control' => 'private, max-age=3600']);
    }
}
