<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Sổ chi phí làm phim: mỗi đoạn video được dịch vụ AI tạo ra (đã tính tiền) là 1 dòng
        Schema::create('video_usages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('video_project_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('campaign_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('provider', 30);
            $table->string('model', 80);
            $table->string('resolution', 10)->nullable();
            $table->unsignedSmallInteger('scene')->nullable();
            $table->unsignedSmallInteger('seconds');
            $table->decimal('cost_usd', 10, 4);
            $table->json('meta')->nullable();
            $table->timestamp('created_at')->nullable()->index();
            $table->index(['organization_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('video_usages');
    }
};
