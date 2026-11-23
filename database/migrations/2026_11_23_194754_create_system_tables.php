<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 80)->index();
            $table->string('subject_type', 120)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->text('description')->nullable();
            $table->json('metadata')->nullable();
            $table->string('ip_hash', 64)->nullable();
            $table->timestamps();
            $table->index(['subject_type', 'subject_id']);
        });

        Schema::create('system_settings', function (Blueprint $table): void {
            $table->string('key', 120)->primary();
            $table->longText('value')->nullable();
            $table->string('type', 24)->default('string');
            $table->text('description')->nullable();
            $table->timestamps();
        });

        Schema::create('backups', function (Blueprint $table): void {
            $table->id();
            $table->string('filename');
            $table->string('disk', 32)->default('backups');
            $table->unsignedBigInteger('size_bytes')->default(0);
            $table->string('status', 24)->default('running');
            $table->text('error')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('backups');
        Schema::dropIfExists('system_settings');
        Schema::dropIfExists('audit_logs');
    }
};
