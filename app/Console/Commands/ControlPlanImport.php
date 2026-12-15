<?php

namespace App\Console\Commands;

use App\Services\Control\ControlPlanImporter;
use Illuminate\Console\Command;

/**
 * [Paket 51] Nazorat rejasini JSON fayldan kiritish. Namuna: database/control_plans/fng_505.json
 *   php artisan lims:reja-import database/control_plans/fng_505.json --guruh=FNG --dry-run   (avval tekshirish)
 *   php artisan lims:reja-import database/control_plans/fng_505.json --guruh=FNG
 * Qayta kiritish xavfsiz: reja kodi bo'yicha yangilanadi; qoidalar fayldagidek almashtiriladi.
 */
class ControlPlanImport extends Command
{
    protected $signature = 'lims:reja-import {file : JSON fayl yo\'li}
        {--lab= : laboratoriya kodi (fayldagidan ustun)}
        {--guruh= : laboratoriya guruhi kodi}
        {--bolim= : buyurtmachi bo\'lim kodi}
        {--dry-run : faqat tekshirish, hech narsa yozilmaydi}';

    protected $description = 'Nazorat rejasini JSON fayldan kiritish (zavod sozlamasi)';

    public function handle(ControlPlanImporter $importer): int
    {
        $file = $this->argument('file');
        $path = is_file($file) ? $file : base_path($file);
        if (! is_file($path)) {
            $this->error("Fayl topilmadi: {$file}");

            return self::FAILURE;
        }
        $data = json_decode(preg_replace('/^\xEF\xBB\xBF/', '', file_get_contents($path)), true);
        if (! is_array($data)) {
            $this->error('JSON o\'qilmadi: ' . json_last_error_msg());

            return self::FAILURE;
        }
        $dry = (bool) $this->option('dry-run');
        ['plan' => $plan, 'report' => $r] = $importer->import($data, array_filter([
            'laboratory' => $this->option('lab'), 'group' => $this->option('guruh'), 'department' => $this->option('bolim'),
        ]), $dry);

        $this->line("Reja: {$data['code']} — nuqtalar: {$r['points']}, qoidalar: {$r['rules']}");
        foreach ($r['warnings'] as $w) {
            $this->warn("  ! {$w}");
        }
        if ($r['missing_elements']) {
            $this->warn('  Topilmagan elementlar (Kataloglar → Elementlar da qo\'shing yoki faylda nomini to\'g\'rilang):');
            foreach (array_unique($r['missing_elements']) as $m) {
                $this->warn("    - {$m}");
            }
        }
        foreach ($r['errors'] as $e) {
            $this->error("  {$e}");
        }
        if ($r['errors']) {
            return self::FAILURE;
        }
        $this->info($dry ? 'Tekshiruv tugadi (--dry-run: hech narsa yozilmadi)' : "Saqlandi: reja #{$plan->id}. Ko'rish/tahrirlash: Kataloglar → Nazorat rejalari");

        return self::SUCCESS;
    }
}
