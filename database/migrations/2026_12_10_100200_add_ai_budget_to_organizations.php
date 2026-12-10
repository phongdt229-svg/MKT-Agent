<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            // Hạn mức chi tiêu AI mỗi tháng (USD) gồm cả viết chữ lẫn làm video; null = dùng AI_MONTHLY_BUDGET_USD
            $table->decimal('ai_monthly_budget_usd', 12, 2)->nullable();
            $table->unsignedTinyInteger('budget_alert_percent')->default(80);
            $table->json('budget_alert_state')->nullable(); // mức đã cảnh báo trong tháng, tránh báo lặp
        });
    }

    public function down(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->dropColumn(['ai_monthly_budget_usd', 'budget_alert_percent', 'budget_alert_state']);
        });
    }
};
