<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Giai đoạn 6 — Agent Execution: Agent thực hiện nhiệm vụ được giao và tạo
 * bản nháp kết quả (có phiên bản). Con người nghiệm thu trước khi hoàn thành.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('task_deliverables', function (Blueprint $table) {
            $table->id();
            $table->foreignId('task_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->text('summary');
            $table->longText('content'); // Markdown
            $table->json('meta')->nullable(); // checklist, assumptions, questions
            $table->string('source', 10); // ai | human
            $table->foreignId('ai_run_id')->nullable()->constrained()->nullOnDelete();
            $table->text('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->unique(['task_id', 'version']);
        });

        Schema::table('tasks', function (Blueprint $table) {
            // null | running | awaiting_review | accepted | failed
            $table->string('execution_status', 20)->nullable()->after('status')->index();
            $table->unsignedInteger('deliverable_version')->default(0)->after('execution_status');
        });

        Schema::table('ai_runs', function (Blueprint $table) {
            $table->foreignId('task_id')->nullable()->after('video_project_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('ai_runs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('task_id');
        });
        Schema::table('tasks', function (Blueprint $table) {
            $table->dropIndex(['execution_status']);
            $table->dropColumn(['execution_status', 'deliverable_version']);
        });
        Schema::dropIfExists('task_deliverables');
    }
};
