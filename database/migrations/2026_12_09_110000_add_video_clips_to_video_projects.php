<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('video_projects', function (Blueprint $table) {
            // Tiến độ từng đoạn video (Gemini tạo mỗi lần 1 đoạn 3–15 giây)
            $table->json('video_clips')->nullable()->after('video_is_mock');
            // Chi phí ước tính của lần làm phim (USD)
            $table->decimal('video_cost_usd', 10, 4)->nullable()->after('video_clips');
        });
    }

    public function down(): void
    {
        Schema::table('video_projects', function (Blueprint $table) {
            $table->dropColumn(['video_clips', 'video_cost_usd']);
        });
    }
};
