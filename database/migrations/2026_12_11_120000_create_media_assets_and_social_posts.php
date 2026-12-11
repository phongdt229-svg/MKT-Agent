<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Thư viện file (ảnh, video, tài liệu) + đính kèm nhiệm vụ, và bài đăng fanpage dạng chữ / ảnh / album.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('media_assets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('campaign_id')->nullable()->constrained()->nullOnDelete();
            $table->nullableMorphs('attachable'); // vd. đính kèm vào nhiệm vụ
            $table->string('kind', 20);            // image | video | document
            $table->string('title', 200)->nullable();
            $table->string('disk', 20)->default('local'); // lưu riêng tư, chỉ phục vụ qua controller có kiểm tra quyền
            $table->string('path', 500);
            $table->string('original_name', 255);
            $table->string('mime', 120);
            $table->unsignedBigInteger('size');
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->decimal('duration', 8, 2)->nullable();
            $table->timestamps();
            $table->index(['organization_id', 'kind', 'created_at']);
        });

        Schema::create('social_posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('campaign_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('social_account_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title', 200);
            $table->string('type', 20)->default('text');   // text | photo | album
            $table->text('brief')->nullable();             // yêu cầu gửi AI viết caption
            $table->text('message')->nullable();           // nội dung / caption đăng
            $table->json('hashtags')->nullable();
            $table->json('media_ids')->nullable();         // ảnh trong thư viện (theo thứ tự)
            $table->json('variants')->nullable();          // các phiên bản caption AI đề xuất
            $table->string('ai_status', 20)->nullable();   // null | running | failed
            $table->string('status', 30)->default('draft');
            $table->unsignedInteger('version')->default(1);
            $table->timestamp('scheduled_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->string('post_id', 120)->nullable();
            $table->string('post_url', 500)->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();
            $table->index(['organization_id', 'status']);
            $table->index(['status', 'scheduled_at']);
        });

        Schema::table('ai_runs', function (Blueprint $table) {
            $table->foreignId('social_post_id')->nullable()->after('video_project_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('ai_runs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('social_post_id');
        });
        Schema::dropIfExists('social_posts');
        Schema::dropIfExists('media_assets');
    }
};
