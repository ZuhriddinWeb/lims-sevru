<?php

namespace App\Console\Commands;

use App\Services\Ciphers\CipherModes;
use Carbon\Carbon;
use Illuminate\Console\Command;

/**
 * [Paket 54] Har soatda (schedule:run orqali): «jadval bo'yicha» rejimidagi bo'limlar uchun bugungi va keyingi
 * kunlarning shifrlarini oldindan beradi, ishlatilmaydigan shifrlarni bekor qiladi. Qayta ishga tushirish xavfsiz.
 *   php artisan lims:shifr-tayyorla
 *   php artisan lims:shifr-tayyorla --date=2026-12-16
 */
class CipherPrepare extends Command
{
    protected $signature = 'lims:shifr-tayyorla {--date= : faqat shu kun (YYYY-MM-DD)}';

    protected $description = "Jadval rejimi: shifrlarni oldindan tayyorlash, eskirganlarini bekor qilish";

    public function handle(CipherModes $modes): int
    {
        if (! CipherModes::ready()) {
            $this->warn("Shifr jadvallari yo'q — avval: php artisan migrate --force");

            return self::SUCCESS;
        }
        $plans = $modes->schedulePlans();
        $this->line('Jadval rejimidagi rejalar: ' . ($plans->isEmpty() ? "yo'q" : $plans->pluck('code')->implode(', ')));
        $r = $this->option('date')
            ? ['issued' => $modes->prepare(Carbon::parse($this->option('date'))), 'voided' => $modes->voidStale()]
            : $modes->prepareAhead();
        $this->info("Berildi: {$r['issued']}, bekor qilindi: {$r['voided']}");

        return self::SUCCESS;
    }
}
