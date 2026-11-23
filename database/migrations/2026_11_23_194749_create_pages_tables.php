<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pages', function (Blueprint $table): void {
            $table->id();
            $table->string('public_id', 24)->unique()->comment('Immutable public identifier used in permanent URL');
            $table->string('qr_token', 32)->unique()->comment('Immutable QR token');
            $table->string('title');
            $table->string('slug')->nullable();
            $table->text('description')->nullable();
            $table->string('status', 24)->default('draft')->index();
            $table->string('editor_mode', 16)->default('sections');
            $table->longText('draft_document');
            $table->longText('published_document')->nullable();
            $table->foreignId('current_version_id')->nullable();
            $table->foreignId('published_version_id')->nullable();
            $table->foreignId('template_id')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('last_editor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at')->nullable()->index();
            $table->timestamp('archived_at')->nullable();
            $table->boolean('is_demo')->default(false);
            $table->boolean('indexable')->default(true);
            $table->string('preview_asset_id', 64)->nullable();
            $table->unsignedBigInteger('views_count')->default(0);
            $table->unsignedBigInteger('scans_count')->default(0);
            $table->timestamps();
            $table->softDeletes();
            $table->index(['status', 'published_at']);
            $table->index(['updated_at', 'id']);
        });

        Schema::create('page_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('page_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('number');
            $table->string('kind', 16)->comment('auto, manual, publish, restore');
            $table->string('label')->nullable();
            $table->longText('document');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['page_id', 'number']);
            $table->index(['page_id', 'created_at']);
        });

        Schema::create('page_publications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('page_id')->constrained()->cascadeOnDelete();
            $table->foreignId('version_id')->nullable()->constrained('page_versions')->nullOnDelete();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 24);
            $table->longText('document_snapshot')->nullable();
            $table->timestamps();
            $table->index(['page_id', 'created_at']);
        });

        Schema::create('editing_locks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('page_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('session_token', 64)->unique();
            $table->timestamp('expires_at')->index();
            $table->timestamps();
        });

        Schema::create('comments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('page_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('body');
            $table->boolean('resolved')->default(false);
            $table->timestamps();
            $table->index(['page_id', 'resolved']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('comments');
        Schema::dropIfExists('editing_locks');
        Schema::dropIfExists('page_publications');
        Schema::dropIfExists('page_versions');
        Schema::dropIfExists('pages');
    }
};
