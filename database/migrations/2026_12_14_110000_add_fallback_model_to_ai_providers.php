<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_providers', function (Blueprint $table) {
            // Model dự phòng: dùng khi model chính quá tải / mất kết nối sau khi đã retry (PLAN §10)
            $table->string('fallback_model', 100)->nullable()->after('default_model');
        });
    }

    public function down(): void
    {
        Schema::table('ai_providers', function (Blueprint $table) {
            $table->dropColumn('fallback_model');
        });
    }
};
