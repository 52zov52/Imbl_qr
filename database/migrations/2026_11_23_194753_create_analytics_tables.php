<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('page_views', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('page_id')->constrained()->cascadeOnDelete();
            $table->foreignId('qr_code_id')->nullable()->constrained()->nullOnDelete();
            $table->string('visitor_hash', 64)->nullable()->index();
            $table->string('session_hash', 64)->nullable();
            $table->string('country', 8)->nullable();
            $table->string('region', 120)->nullable();
            $table->string('user_agent_hash', 64)->nullable();
            $table->string('referrer_host', 160)->nullable();
            $table->boolean('is_bot')->default(false);
            $table->boolean('is_qr')->default(false);
            $table->timestamp('created_at')->index();
            $table->index(['page_id', 'created_at']);
        });

        Schema::create('analytics_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('page_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('media_asset_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 48);
            $table->string('visitor_hash', 64)->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('created_at')->index();
            $table->index(['type', 'created_at']);
            $table->index(['page_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('analytics_events');
        Schema::dropIfExists('page_views');
    }
};
