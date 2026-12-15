<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * [Paket 49] Qabul nuqtalari va foydalanuvchi profili.
 *
 *   receive_points                    — laboratoriyaning namuna qabul qiladigan xonasi/binosi
 *   receive_point_groups              — nuqta qaysi guruhlar uchun qabul qiladi (ko'p-ko'p, tartib bilan)
 *   receive_point_moves               — buyurtmani boshqa nuqtaga uzatish tarixi (sabab bilan)
 *   sample_requests.receive_point_id  — buyurtma qaysi nuqtaga keladi
 *   users.employee_number             — tabel raqami
 *   users.receive_point_id            — xodimning ish joyi (qabul nuqtasi)
 *   users.kiosk_pin, kiosk_pin_set_at — kiosk uchun PIN (faqat xesh saqlanadi)
 *   Foto — mavjud users.avatar ustuniga (fayl yo'li) yoziladi.
 *
 * Faqat qo'shadi; mavjud ma'lumot o'zgarmaydi. Bog'lanishlar indeks bilan (SQL Server uchun FK yo'q).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('receive_points')) {
            Schema::create('receive_points', function (Blueprint $table) {
                $table->id();
                $table->string('code', 50)->unique();
                $table->string('name_ru');
                $table->string('name_uz');
                $table->string('name_en');
                $table->unsignedBigInteger('laboratory_id')->nullable()->index();
                $table->string('building', 191)->nullable();
                $table->string('room', 100)->nullable();
                $table->string('work_hours', 191)->nullable();
                $table->text('notes')->nullable();
                $table->unsignedInteger('sort_order')->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('receive_point_groups')) {
            Schema::create('receive_point_groups', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('receive_point_id')->index();
                $table->unsignedBigInteger('laboratory_group_id')->index();
                $table->unsignedInteger('sort_order')->default(1);
                $table->timestamps();
                $table->unique(['receive_point_id', 'laboratory_group_id']);
            });
        }

        if (! Schema::hasTable('receive_point_moves')) {
            Schema::create('receive_point_moves', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('sample_request_id')->index();
                $table->unsignedBigInteger('from_point_id')->nullable();
                $table->unsignedBigInteger('to_point_id');
                $table->string('reason', 500);
                $table->unsignedBigInteger('user_id')->nullable();
                $table->timestamp('created_at')->nullable();
            });
        }

        if (! Schema::hasColumn('sample_requests', 'receive_point_id')) {
            Schema::table('sample_requests', function (Blueprint $table) {
                $table->unsignedBigInteger('receive_point_id')->nullable()->index();
            });
        }

        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'employee_number')) {
                $table->string('employee_number', 30)->nullable()->index();
            }
            if (! Schema::hasColumn('users', 'receive_point_id')) {
                $table->unsignedBigInteger('receive_point_id')->nullable()->index();
            }
            if (! Schema::hasColumn('users', 'kiosk_pin')) {
                $table->string('kiosk_pin')->nullable();
            }
            if (! Schema::hasColumn('users', 'kiosk_pin_set_at')) {
                $table->timestamp('kiosk_pin_set_at')->nullable();
            }
        });
    }

    public function down(): void
    {
        // Serverlarda rollback ishlatilmaydi (faqat oldinga)
    }
};
