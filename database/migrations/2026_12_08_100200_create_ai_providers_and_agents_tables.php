<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_providers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('type', 30); // anthropic | openai_compatible | mock
            $table->string('base_url')->nullable();
            $table->string('default_model');
            $table->json('models')->nullable();
            $table->text('api_key')->nullable(); // mã hóa bằng cast "encrypted"
            $table->string('api_key_last4', 4)->nullable();
            $table->unsignedInteger('timeout_seconds')->default(180);
            $table->boolean('enabled')->default(true)->index();
            $table->timestamp('last_checked_at')->nullable();
            $table->string('last_check_status', 20)->nullable();
            $table->string('last_check_message', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('agents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('code', 60);
            $table->string('role');
            $table->text('description')->nullable();
            $table->longText('system_instructions')->nullable();
            $table->foreignId('provider_id')->nullable()->constrained('ai_providers')->nullOnDelete();
            $table->string('model')->nullable();
            $table->json('input_schema')->nullable();
            $table->json('output_schema')->nullable();
            $table->json('capabilities')->nullable();
            $table->boolean('enabled')->default(true)->index();
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['organization_id', 'code']);
        });

        Schema::create('agent_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agent_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->json('snapshot');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->unique(['agent_id', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_versions');
        Schema::dropIfExists('agents');
        Schema::dropIfExists('ai_providers');
    }
};
