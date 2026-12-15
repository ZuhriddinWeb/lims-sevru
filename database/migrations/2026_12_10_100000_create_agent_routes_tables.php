<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * [Paket 50] Buyurtmachi yo'nalishlari, agent cheklovlari, o'rinbosarlar (kiosk uchun).
 *
 *   department_routes   — yo'nalish: bo'lim → namuna olish nuqtasi/sarlavha → tur, holat, profil, guruh → qabul nuqtasi
 *   agent_route_limits  — agent faqat shu yo'nalishlar bilan ishlaydi (bo'limda yozuvi bo'lmasa — hammasi)
 *   agent_substitutes   — o'rinbosar: sana oralig'ida boshqa agent nomidan (uning bo'limlari va cheklovlari bilan)
 *
 * Faqat qo'shadi. Bog'lanishlar indeks bilan (SQL Server uchun FK yo'q).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('department_routes')) {
            Schema::create('department_routes', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('customer_department_id')->index();
                $table->string('title', 120);                              // kioskdagi tugma: «605-1-9 · 3-konteyner»
                $table->string('container_no', 30)->nullable();
                $table->string('default_code', 64)->nullable();            // shifr/raqam maydoniga oldindan
                $table->unsignedBigInteger('svodka_point_id')->nullable(); // buyurtmachi spravochnigidagi nuqta (lab ko'rmaydi)
                $table->unsignedBigInteger('sample_type_id')->nullable();
                $table->unsignedBigInteger('sample_state_id')->nullable();
                $table->unsignedBigInteger('test_profile_id')->nullable();
                $table->unsignedBigInteger('laboratory_group_id')->nullable();
                $table->unsignedBigInteger('receive_point_id')->nullable(); // bo'sh — guruhning sukut nuqtasi
                $table->unsignedInteger('sort_order')->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('agent_route_limits')) {
            Schema::create('agent_route_limits', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->index();
                $table->unsignedBigInteger('department_route_id')->index();
                $table->timestamps();
                $table->unique(['user_id', 'department_route_id']);
            });
        }

        if (! Schema::hasTable('agent_substitutes')) {
            Schema::create('agent_substitutes', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('absent_user_id')->index();
                $table->unsignedBigInteger('substitute_user_id')->index();
                $table->date('date_from');
                $table->date('date_to');
                $table->string('note', 191)->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        // Serverlarda rollback ishlatilmaydi (faqat oldinga)
    }
};
