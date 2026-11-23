<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('media_assets', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('original_name');
            $table->string('path');
            $table->string('disk', 32)->default('public');
            $table->string('mime_type', 128);
            $table->string('kind', 24);
            $table->unsignedBigInteger('size_bytes');
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->unsignedInteger('duration_seconds')->nullable();
            $table->string('status', 24)->default('ready');
            $table->json('variants')->nullable();
            $table->json('metadata')->nullable();
            $table->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['kind', 'status']);
            $table->index(['created_at', 'id']);
        });

        Schema::create('page_media_relations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('page_id')->constrained()->cascadeOnDelete();
            $table->foreignId('media_asset_id')->constrained()->cascadeOnDelete();
            $table->string('context', 48)->nullable();
            $table->timestamps();
            $table->unique(['page_id', 'media_asset_id', 'context'], 'page_media_relation_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('page_media_relations');
        Schema::dropIfExists('media_assets');
    }
};
