<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phòng sản xuất nội dung: viết kịch bản (AI) → làm phim AI → duyệt → đăng fanpage.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('social_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('platform', 20)->default('facebook');
            $table->string('name');
            $table->string('page_id', 64);
            // mock: giả lập (không gọi Facebook) | live: đăng thật qua Graph API
            $table->string('mode', 10)->default('mock');
            $table->text('access_token')->nullable(); // mã hóa (cast encrypted)
            $table->string('token_last4', 4)->nullable();
            $table->boolean('enabled')->default(true);
            $table->timestamp('last_checked_at')->nullable();
            $table->string('last_check_status', 10)->nullable();
            $table->string('last_check_message', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['organization_id', 'platform', 'page_id']);
        });

        Schema::create('video_projects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('campaign_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('social_account_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->text('brief');
            $table->string('tone', 100)->nullable();
            $table->unsignedSmallInteger('duration_seconds')->default(120);
            $table->string('aspect_ratio', 10)->default('16:9');
            $table->boolean('auto_render')->default(true);
            // draft | scripting | script_ready | rendering | pending_approval | changes_requested
            // | publishing | published | publish_failed | rejected | failed
            $table->string('status', 30)->default('draft')->index();
            $table->json('script')->nullable();
            $table->text('caption')->nullable();
            $table->json('hashtags')->nullable();
            $table->unsignedInteger('script_version')->default(0);
            $table->string('script_source', 10)->nullable(); // ai | human
            $table->string('video_provider', 30)->nullable();
            $table->string('video_job_ref')->nullable();
            $table->string('video_url', 2048)->nullable();
            $table->boolean('video_is_mock')->default(false);
            $table->unsignedSmallInteger('render_attempts')->default(0);
            $table->timestamp('render_started_at')->nullable();
            $table->timestamp('rendered_at')->nullable();
            $table->string('post_id')->nullable();
            $table->string('post_url', 2048)->nullable();
            $table->timestamp('published_at')->nullable();
            $table->string('last_error', 1000)->nullable();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['organization_id', 'status']);
        });

        Schema::table('ai_runs', function (Blueprint $table) {
            $table->foreignId('video_project_id')->nullable()->after('ai_plan_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('ai_runs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('video_project_id');
        });
        Schema::dropIfExists('video_projects');
        Schema::dropIfExists('social_accounts');
    }
};
