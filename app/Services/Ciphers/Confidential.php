<?php

namespace App\Services\Ciphers;

use App\Models\Sample;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;

/**
 * [Paket 53] Maxfiy namuna: tahlilchi faqat ichki shifrni (proba kodi) ko'radi — nuqta, buyurtmachi bo'lim,
 * bo'lim shifri va manba unga yashiriladi. Ko'rish huquqi: admin va «ciphers.see_source» (qabul, rahbar).
 * Namuna maxfiy bo'ladi: maxfiy bo'limdan yoki maxfiy nazorat rejasidan kelganda.
 */
class Confidential
{
    public const SOURCE_FIELDS = ['sample_number', 'source_document', 'source_division', 'customer_code', 'customer_department_id', 'handed_over_by'];
    public const RELATIONS = ['customer_department', 'customerDepartment'];

    private static ?bool $canSee = null;
    private static ?int $forUser = null;

    public static function ready(): bool
    {
        static $r = null;

        return $r ??= Schema::hasColumn('samples', 'is_confidential');
    }

    /** Joriy foydalanuvchi manbani ko'ra oladimi (konsol, test, mehmon — ha: maskalash faqat foydalanuvchiga) */
    public static function canSeeSource(): bool
    {
        $u = Auth::user();
        if (! $u) {
            return true;
        }
        if (self::$forUser !== (int) $u->id) {
            self::$forUser = (int) $u->id;
            self::$canSee = $u->isAdmin() || $u->hasPermission('ciphers.see_source');
        }

        return self::$canSee;
    }

    public static function hides(Sample $s): bool
    {
        return (bool) ($s->getAttributes()['is_confidential'] ?? false) && ! self::canSeeSource();
    }

    /** Sample::toArray natijasini maskalash */
    public static function mask(array $a, Sample $s): array
    {
        if (! self::hides($s)) {
            return $a;
        }
        foreach (self::SOURCE_FIELDS as $f) {
            if (array_key_exists($f, $a)) {
                $a[$f] = null;
            }
        }
        foreach (self::RELATIONS as $r) {
            if (array_key_exists($r, $a)) {
                $a[$r] = null;
            }
        }
        $a['confidential_masked'] = true;

        return $a;
    }

    /** Bitta qiymat (qo'lda yig'iladigan javoblar uchun) */
    public static function field(Sample $s, string $field)
    {
        return self::hides($s) ? null : $s->{$field};
    }

    /** Test va uzoq jarayonlar uchun keshni tozalash */
    public static function reset(): void
    {
        self::$canSee = null;
        self::$forUser = null;
    }
}
