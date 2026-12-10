<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Ảnh chụp số liệu bài đăng theo thời gian (để vẽ biểu đồ tăng trưởng)
        Schema::create('post_metrics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('video_project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('campaign_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('captured_at');
            $table->unsignedBigInteger('views')->default(0);
            $table->unsignedBigInteger('reach')->default(0);
            $table->unsignedBigInteger('impressions')->default(0);
            $table->unsignedBigInteger('reactions')->default(0);
            $table->unsignedBigInteger('comments')->default(0);
            $table->unsignedBigInteger('shares')->default(0);
            $table->unsignedBigInteger('clicks')->nullable();
            $table->decimal('avg_watch_seconds', 8, 1)->nullable();
            $table->string('source', 20);
            $table->index(['video_project_id', 'captured_at']);
            $table->index(['organization_id', 'captured_at']);
        });

        Schema::table('video_projects', function (Blueprint $table) {
            $table->json('metrics')->nullable()->after('post_url');
            $table->timestamp('metrics_synced_at')->nullable()->after('metrics');
            $table->string('metrics_error', 500)->nullable()->after('metrics_synced_at');
        });

        // KPI của chiến dịch: chỉ số tự động (từ bài đăng) hoặc nhập tay (khách tiềm năng, đơn, doanh thu…)
        Schema::create('campaign_kpis', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('campaign_id')->constrained()->cascadeOnDelete();
            $table->string('metric', 30);
            $table->string('label', 120)->nullable();
            $table->decimal('target', 18, 2);
            $table->decimal('manual_actual', 18, 2)->nullable();
            $table->timestamp('achieved_at')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['campaign_id', 'metric']);
        });

        Schema::table('campaigns', function (Blueprint $table) {
            $table->decimal('ad_spend', 16, 0)->nullable()->after('budget');
        });
    }

    public function down(): void
    {
        Schema::table('campaigns', fn (Blueprint $t) => $t->dropColumn('ad_spend'));
        Schema::dropIfExists('campaign_kpis');
        Schema::table('video_projects', fn (Blueprint $t) => $t->dropColumn(['metrics', 'metrics_synced_at', 'metrics_error']));
        Schema::dropIfExists('post_metrics');
    }
};
