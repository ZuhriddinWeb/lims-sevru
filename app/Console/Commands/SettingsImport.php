<?php

namespace App\Console\Commands;

use App\Services\Settings\SettingsImporter;
use Illuminate\Console\Command;

/**
 * [Paket 52] Zavod sozlamasini JSON fayldan kiritish. Namuna: database/sozlamalar/fng_reagentlar.json
 *   php artisan lims:sozlama-import database/sozlamalar/fng_reagentlar.json --dry-run   (avval tekshirish)
 *   php artisan lims:sozlama-import database/sozlamalar/fng_reagentlar.json
 */
class SettingsImport extends Command
{
    protected $signature = 'lims:sozlama-import {file : JSON fayl yo\'li} {--dry-run : faqat tekshirish, hech narsa yozilmaydi}';

    protected $description = 'Sozlama: elementlar, bo\'limlar, namuna turlari, profillar (me\'yor, jurnal), yo\'nalishlar — JSON fayldan';

    public function handle(SettingsImporter $importer): int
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
        $r = $importer->import($data, $dry);
        foreach (['created' => 'Yaratiladi', 'updated' => 'Yangilanadi'] as $k => $label) {
            if ($r[$k]) {
                $this->line(($dry ? $label : str_replace('adi', 'di', $label)) . ' (' . count($r[$k]) . '):');
                foreach ($r[$k] as $x) {
                    $this->line("  - {$x}");
                }
            }
        }
        foreach (array_unique($r['warnings']) as $w) {
            $this->warn("  ! {$w}");
        }
        foreach (array_unique($r['errors']) as $e) {
            $this->error("  {$e}");
        }
        if ($r['errors']) {
            $this->error('Hech narsa yozilmadi — xatolarni tuzating.');

            return self::FAILURE;
        }
        $this->info($dry ? 'Tekshiruv tugadi (--dry-run: hech narsa yozilmadi)' : 'Saqlandi.');

        return self::SUCCESS;
    }
}
