<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Hồ sơ thương hiệu: dữ liệu đã được con người xác nhận, đưa vào mọi yêu cầu gửi AI
        Schema::create('brand_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('name', 150)->nullable();
            $table->string('tagline', 255)->nullable();
            $table->text('description')->nullable();
            $table->text('voice')->nullable();
            $table->text('audience')->nullable();
            $table->json('dos')->nullable();
            $table->json('donts')->nullable();
            $table->json('banned_words')->nullable();
            $table->json('approved_claims')->nullable();
            $table->json('hashtags')->nullable();
            $table->string('website', 255)->nullable();
            $table->string('contact', 255)->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('brand_products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('name', 150);
            $table->text('description')->nullable();
            $table->decimal('price', 14, 0)->nullable();
            $table->string('price_note', 60)->nullable();
            $table->string('promo', 255)->nullable();
            $table->date('promo_until')->nullable();
            $table->string('url', 255)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['organization_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('brand_products');
        Schema::dropIfExists('brand_profiles');
    }
};
