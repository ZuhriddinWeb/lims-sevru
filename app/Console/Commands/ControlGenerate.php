<?php

namespace App\Console\Commands;

use App\Services\Control\ControlPlans;
use Illuminate\Console\Command;

/**
 * [Paket 51] Har 10 daqiqada (php artisan schedule:run orqali): faol nazorat rejalaridan joriy va keyingi smena
 * namunalarini tayyorlaydi, smenasi tugagan kelmaganlarni «kelmadi» deb yopadi. Qo'lda ishga tushirish xavfsiz.
 */
class ControlGenerate extends Command
{
    protected $signature = 'control:generate';

    protected $description = 'Nazorat rejalari: smena namunalarini tayyorlash, kelmaganlarni yopish';

    public function handle(ControlPlans $plans): int
    {
        if (! ControlPlans::ready()) {
            $this->warn('control_plans jadvali yo\'q — avval: php artisan migrate --force');

            return self::SUCCESS;
        }
        $n = $plans->generateCurrent();
        $m = $plans->closeMissed();
        $this->line("Tayyorlandi/yangilandi: {$n}, kelmadi: {$m}");

        return self::SUCCESS;
    }
}
