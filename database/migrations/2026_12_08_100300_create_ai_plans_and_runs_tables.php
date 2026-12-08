<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('campaign_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->json('input');
            // generating | pending_approval | changes_requested | approved | rejected | failed
            $table->string('status', 30)->default('generating')->index();
            $table->unsignedInteger('current_version')->default(0);
            $table->string('idempotency_key', 100)->nullable();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('tasks_created_at')->nullable();
            $table->timestamps();

            $table->unique(['organization_id', 'idempotency_key']);
        });

        Schema::create('ai_runs', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('type', 40); // plan_generation | plan_revision
            $table->foreignId('campaign_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('ai_plan_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('agent_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('agent_version')->nullable();
            $table->foreignId('provider_id')->nullable()->constrained('ai_providers')->nullOnDelete();
            $table->string('model')->nullable();
            $table->json('input_summary')->nullable();
            $table->longText('output')->nullable();
            // queued | running | succeeded | failed | cancelled | timeout
            $table->string('status', 20)->default('queued')->index();
            $table->string('error_code', 60)->nullable();
            $table->string('error_message', 1000)->nullable();
            $table->unsignedInteger('input_tokens')->nullable();
            $table->unsignedInteger('output_tokens')->nullable();
            $table->decimal('estimated_cost', 12, 6)->nullable();
            $table->string('currency', 3)->default('USD');
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'created_at']);
        });

        Schema::create('ai_plan_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ai_plan_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->json('content');
            $table->string('source', 20); // ai | human
            $table->foreignId('ai_run_id')->nullable()->constrained()->nullOnDelete();
            $table->text('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->unique(['ai_plan_id', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_plan_versions');
        Schema::dropIfExists('ai_runs');
        Schema::dropIfExists('ai_plans');
    }
};
