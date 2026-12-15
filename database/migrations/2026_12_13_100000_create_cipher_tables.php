<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * [Paket 53] Shifrlar: smena shifr varaqlari (oldindan chop etilgan kodlar), yorliqlar, maxfiy namunalar.
 *   cipher_batches        — bitta chop etish (bo'lim, sana, smena, nechta kod)
 *   cipher_codes          — har bir kod: bo'sh → ishlatilgan (namuna bilan) yoki bekor qilingan
 *   customer_departments  — + is_confidential (maxfiy bo'lim: tahlilchi nuqta va buyurtmachini ko'rmaydi)
 *   control_plans         — + is_confidential
 *   samples               — + is_confidential
 * Faqat qo'shadi; mavjud ma'lumotga tegmaydi.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('cipher_batches')) {
            Schema::create('cipher_batches', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('customer_department_id')->nullable()->index();
                $table->unsignedBigInteger('department_route_id')->nullable();
                $table->date('shift_date')->index();
                $table->unsignedBigInteger('lab_shift_id')->nullable();
                $table->unsignedInteger('quantity');
                $table->string('notes', 191)->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedInteger('print_count')->default(0);
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('cipher_codes')) {
            Schema::create('cipher_codes', function (Blueprint $table) {
                $table->id();
                $table->string('code', 32)->unique();
                $table->unsignedBigInteger('cipher_batch_id')->index();
                $table->unsignedBigInteger('customer_department_id')->nullable()->index();
                $table->string('status', 10)->default('free')->index(); // free | used | void
                $table->unsignedBigInteger('sample_id')->nullable()->index();
                $table->dateTime('used_at')->nullable();
                $table->timestamps();
            });
        }
        foreach (['customer_departments', 'control_plans', 'samples'] as $t) {
            if (Schema::hasTable($t) && ! Schema::hasColumn($t, 'is_confidential')) {
                Schema::table($t, function (Blueprint $table) {
                    $table->boolean('is_confidential')->default(false);
                });
            }
        }
    }

    public function down(): void
    {
        // Ataylab bo'sh: serverda rollback ishlatilmaydi
    }
};
