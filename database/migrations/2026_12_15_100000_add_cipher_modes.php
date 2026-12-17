<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * [Paket 54] Shifr berish rejimlari: qo'lda (P53) | jadval bo'yicha oldindan | avtomatik.
 *   customer_departments.cipher_mode — bo'lim rejimi (bo'sh = umumiy sozlama)
 *   cipher_batches.source            — manual | plan | auto
 *   cipher_codes.control_sample_id   — rejadagi kutilayotgan namuna (jadval rejimi)
 *   cipher_codes.label               — bo'lim uchun: qaysi nuqta / yo'nalish (laboratoriya tahlilchisiga ko'rinmaydi)
 *   cipher_codes.due_at              — namuna kelishi kerak bo'lgan payt
 *   cipher_codes.print_count         — necha marta chop etilgan
 *   control_samples.cipher_code      — kutilayotgan namunaga oldindan berilgan shifr
 * Faqat qo'shadi; mavjud ma'lumotga tegmaydi.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('customer_departments') && ! Schema::hasColumn('customer_departments', 'cipher_mode')) {
            Schema::table('customer_departments', function (Blueprint $table) {
                $table->string('cipher_mode', 10)->nullable();
            });
        }
        if (Schema::hasTable('cipher_batches') && ! Schema::hasColumn('cipher_batches', 'source')) {
            Schema::table('cipher_batches', function (Blueprint $table) {
                $table->string('source', 10)->default('manual');
            });
        }
        if (Schema::hasTable('cipher_codes')) {
            foreach ([
                'control_sample_id' => fn (Blueprint $t) => $t->unsignedBigInteger('control_sample_id')->nullable()->index(),
                'label'             => fn (Blueprint $t) => $t->string('label', 100)->nullable(),
                'due_at'            => fn (Blueprint $t) => $t->dateTime('due_at')->nullable(),
                'print_count'       => fn (Blueprint $t) => $t->unsignedInteger('print_count')->default(0),
            ] as $col => $def) {
                if (! Schema::hasColumn('cipher_codes', $col)) {
                    Schema::table('cipher_codes', fn (Blueprint $t) => $def($t));
                }
            }
        }
        if (Schema::hasTable('control_samples') && ! Schema::hasColumn('control_samples', 'cipher_code')) {
            Schema::table('control_samples', function (Blueprint $table) {
                $table->string('cipher_code', 32)->nullable();
            });
        }
    }

    public function down(): void
    {
        // Ataylab bo'sh: serverda rollback ishlatilmaydi
    }
};
