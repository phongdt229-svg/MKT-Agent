<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Số liệu (lượt xem, tiếp cận, tương tác) cho bài đăng chữ / ảnh / album, giống video. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('social_posts', function (Blueprint $table) {
            $table->json('metrics')->nullable()->after('post_url');
            $table->timestamp('metrics_synced_at')->nullable()->after('metrics');
            $table->string('metrics_error', 500)->nullable()->after('metrics_synced_at');
        });

        Schema::table('post_metrics', function (Blueprint $table) {
            $table->unsignedBigInteger('video_project_id')->nullable()->change();
            $table->foreignId('social_post_id')->nullable()->after('video_project_id')->constrained()->cascadeOnDelete();
            $table->index(['social_post_id', 'captured_at']);
        });
    }

    public function down(): void
    {
        Schema::table('post_metrics', function (Blueprint $table) {
            $table->dropIndex(['social_post_id', 'captured_at']);
            $table->dropConstrainedForeignId('social_post_id');
        });
        Schema::table('social_posts', fn (Blueprint $t) => $t->dropColumn(['metrics', 'metrics_synced_at', 'metrics_error']));
    }
};
