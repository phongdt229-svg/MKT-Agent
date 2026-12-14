<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Kho kiến thức: tài liệu đã được con người xác nhận (FAQ, chính sách, mô tả chi tiết…) để AI tra cứu khi viết
        Schema::create('knowledge_docs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('brand_product_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title', 200);
            $table->string('category', 30)->default('other');
            $table->json('tags')->nullable();
            $table->longText('content');
            $table->string('source_name', 255)->nullable(); // tên file đã tải lên (nếu có)
            $table->boolean('always_include')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('used_count')->default(0);
            $table->timestamp('last_used_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['organization_id', 'is_active']);
        });

        // Mẫu video: lưu sẵn yêu cầu hay dùng để tạo video nhanh / hàng loạt
        Schema::create('video_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('name', 150);
            $table->string('title', 200)->nullable();
            $table->text('brief');
            $table->string('tone', 100)->nullable();
            $table->unsignedSmallInteger('duration_seconds')->default(120);
            $table->foreignId('social_account_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('campaign_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('used_count')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('video_templates');
        Schema::dropIfExists('knowledge_docs');
    }
};
