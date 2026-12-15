<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * [Paket 51] Nazorat rejasi (rejali / texnologik nazorat) va smenalik ishchi varaq.
 *
 *   control_plans        — reja: laboratoriya, bajaruvchi guruh, buyurtmachi bo'lim, qabul nuqtasi, namuna turi,
 *                          smenalik ishchi varaq shabloni, kechikish chegarasi
 *   control_plan_points  — rejadagi namuna olish nuqtalari (505-1 … 505-8, 11 … 46-reaktorlar …)
 *   control_plan_rules   — qoida: qaysi nuqtalar × qaysi soatlar × hafta kunlari × qaysi elementlar
 *   control_samples      — kutilayotgan namunalar (rejadan har smena yaratiladi): kutilmoqda | qabul | kelmadi | o'tkazildi
 *   control_shift_sheets — smena bo'yicha ochilgan ishchi varaqlar zanjiri (varaq to'lsa — keyingisi)
 *
 * Hech bir zavod, nuqta yoki soat kodga yozilmaydi — hammasi shu jadvallarda.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('control_plans')) {
            Schema::create('control_plans', function (Blueprint $table) {
                $table->id();
                $table->string('code', 50)->unique();
                $table->string('name_ru');
                $table->string('name_uz');
                $table->string('name_en');
                $table->unsignedBigInteger('laboratory_id')->nullable()->index();
                $table->unsignedBigInteger('laboratory_group_id')->nullable()->index();
                $table->unsignedBigInteger('customer_department_id')->nullable()->index();
                $table->unsignedBigInteger('receive_point_id')->nullable();
                $table->unsignedBigInteger('sample_type_id')->nullable();
                $table->unsignedBigInteger('sample_state_id')->nullable();
                $table->string('state_of_matter', 10)->default('liquid');
                $table->unsignedBigInteger('worksheet_template_id')->nullable();
                $table->unsignedSmallInteger('late_minutes')->default(30);
                $table->text('notes')->nullable();
                $table->unsignedInteger('sort_order')->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('control_plan_points')) {
            Schema::create('control_plan_points', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('control_plan_id')->index();
                $table->string('code', 60);
                $table->string('name', 191)->nullable();
                $table->unsignedInteger('sort_order')->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
                $table->unique(['control_plan_id', 'code']);
            });
        }
        if (! Schema::hasTable('control_plan_rules')) {
            Schema::create('control_plan_rules', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('control_plan_id')->index();
                $table->string('title', 191);
                $table->text('times');                 // ["08:00","12:00", …]
                $table->text('weekdays')->nullable();  // [1..7] (1 — dushanba); bo'sh — har kuni
                $table->text('point_ids')->nullable(); // bo'sh — rejaning barcha nuqtalari
                $table->text('element_ids');           // [id, …]
                $table->string('note', 191)->nullable();
                $table->unsignedInteger('sort_order')->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('control_samples')) {
            Schema::create('control_samples', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('control_plan_id');
                $table->unsignedBigInteger('point_id');
                $table->dateTime('due_at');
                $table->date('shift_date');
                $table->unsignedBigInteger('lab_shift_id')->nullable();
                $table->text('element_ids');
                $table->string('status', 12)->default('expected'); // expected | received | missed | skipped
                $table->dateTime('received_at')->nullable();
                $table->unsignedBigInteger('received_by')->nullable();
                $table->string('skip_reason', 191)->nullable();
                $table->unsignedBigInteger('sample_id')->nullable()->index();
                $table->timestamps();
                $table->unique(['control_plan_id', 'point_id', 'due_at']);
                $table->index(['control_plan_id', 'shift_date', 'lab_shift_id']);
                $table->index(['status', 'due_at']);
            });
        }
        if (! Schema::hasTable('control_shift_sheets')) {
            Schema::create('control_shift_sheets', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('control_plan_id');
                $table->date('shift_date');
                $table->unsignedBigInteger('lab_shift_id')->nullable();
                $table->unsignedBigInteger('worksheet_id')->index();
                $table->unsignedSmallInteger('seq')->default(1);
                $table->timestamps();
                $table->index(['control_plan_id', 'shift_date', 'lab_shift_id']);
            });
        }
    }

    public function down(): void
    {
        // Serverlarda rollback ishlatilmaydi (faqat oldinga)
    }
};
