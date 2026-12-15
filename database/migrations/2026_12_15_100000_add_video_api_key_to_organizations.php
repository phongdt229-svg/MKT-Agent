<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // API key làm phim riêng của tổ chức (Admin nhập trên giao diện). Trống = dùng GEMINI_API_KEY trong .env
        Schema::table('organizations', function (Blueprint $table) {
            $table->text('video_api_key')->nullable();           // mã hóa bằng cast "encrypted"
            $table->string('video_api_key_last4', 4)->nullable();
            $table->timestamp('video_api_key_checked_at')->nullable();
            $table->string('video_api_key_check_status', 20)->nullable();
            $table->string('video_api_key_check_message', 500)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->dropColumn(['video_api_key', 'video_api_key_last4', 'video_api_key_checked_at', 'video_api_key_check_status', 'video_api_key_check_message']);
        });
    }
};
