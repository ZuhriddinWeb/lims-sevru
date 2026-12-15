<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * [Paket 48] Namuna turlari va holatlari.
 *
 *   sample_states                      — holatlar ma'lumotnomasi: suyuq, quyuq (pulpa), qattiq, kukun, eritma …
 *                                        matter — eski «agregat holat» maydoniga moslik (liquid | solid)
 *   sample_types                       — namuna turlari: bo'tana, ruda, kek, suv …
 *   sample_type_states                 — tur qaysi holatlarda qabul qilinadi (galochka)
 *   test_profiles.sample_type_id       — profil qaysi namuna turiga tegishli
 *   test_profiles.sample_state_id      — profil qaysi holat uchun (turning holatlaridan)
 *   samples.sample_type_id / sample_state_id — namunaning turi va haqiqiy holati
 *
 * Faqat qo'shadi; mavjud ma'lumot o'zgarmaydi. Bog'lanishlar indeks bilan (SQL Server uchun FK yo'q).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('sample_states')) {
            Schema::create('sample_states', function (Blueprint $table) {
                $table->id();
                $table->string('code', 30)->unique();
                $table->string('name_ru');
                $table->string('name_uz');
                $table->string('name_en');
                $table->string('matter', 10)->default('solid'); // liquid | solid
                $table->unsignedInteger('sort_order')->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('sample_types')) {
            Schema::create('sample_types', function (Blueprint $table) {
                $table->id();
                $table->string('code', 50)->unique();
                $table->string('name_ru');
                $table->string('name_uz');
                $table->string('name_en');
                $table->unsignedBigInteger('laboratory_id')->nullable()->index();
                $table->string('default_amount', 50)->nullable();  // masalan: 500 ml
                $table->string('hazard', 191)->nullable();         // masalan: sianid — ehtiyot bo'ling
                $table->text('notes')->nullable();
                $table->unsignedInteger('sort_order')->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('sample_type_states')) {
            Schema::create('sample_type_states', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('sample_type_id')->index();
                $table->unsignedBigInteger('sample_state_id')->index();
                $table->timestamps();
                $table->unique(['sample_type_id', 'sample_state_id']);
            });
        }

        Schema::table('test_profiles', function (Blueprint $table) {
            if (! Schema::hasColumn('test_profiles', 'sample_type_id')) {
                $table->unsignedBigInteger('sample_type_id')->nullable()->index();
            }
            if (! Schema::hasColumn('test_profiles', 'sample_state_id')) {
                $table->unsignedBigInteger('sample_state_id')->nullable()->index();
            }
        });

        Schema::table('samples', function (Blueprint $table) {
            if (! Schema::hasColumn('samples', 'sample_type_id')) {
                $table->unsignedBigInteger('sample_type_id')->nullable()->index();
            }
            if (! Schema::hasColumn('samples', 'sample_state_id')) {
                $table->unsignedBigInteger('sample_state_id')->nullable()->index();
            }
        });
    }

    public function down(): void
    {
        // Serverlarda rollback ishlatilmaydi (faqat oldinga)
    }
};
