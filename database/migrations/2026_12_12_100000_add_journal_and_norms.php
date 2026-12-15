<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * [Paket 52] Qog'oz jurnal raqami (profil va ishchi varaq shablonida) va profil elementlari me'yori (min/max).
 * Faqat ustun qo'shadi; mavjud ma'lumotga tegmaydi.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['test_profiles', 'worksheet_templates'] as $t) {
            if (Schema::hasTable($t) && ! Schema::hasColumn($t, 'journal_no')) {
                Schema::table($t, function (Blueprint $table) {
                    $table->string('journal_no', 30)->nullable();
                });
            }
        }
        if (Schema::hasTable('test_profile_element') && ! Schema::hasColumn('test_profile_element', 'norm_min')) {
            Schema::table('test_profile_element', function (Blueprint $table) {
                $table->decimal('norm_min', 20, 6)->nullable();
                $table->decimal('norm_max', 20, 6)->nullable();
                $table->string('norm_note', 100)->nullable(); // masalan: «TU 2121-001», «sex chegarasi»
            });
        }
    }

    public function down(): void
    {
        // Ataylab bo'sh: serverda rollback ishlatilmaydi, ma'lumot yo'qolmasin
    }
};
