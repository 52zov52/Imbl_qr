<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('qr_codes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('page_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('token', 32)->unique();
            $table->string('target_url', 512);
            $table->string('foreground', 16)->default('#102A43');
            $table->string('background', 16)->default('#FFFFFF');
            $table->string('logo_asset_id', 64)->nullable();
            $table->unsignedInteger('size')->default(640);
            $table->unsignedInteger('margin')->default(16);
            $table->string('corner_style', 24)->default('rounded');
            $table->string('caption')->nullable();
            $table->unsignedTinyInteger('error_correction')->default(3);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('qr_scans', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('qr_code_id')->constrained()->cascadeOnDelete();
            $table->foreignId('page_id')->constrained()->cascadeOnDelete();
            $table->string('visitor_hash', 64)->nullable()->index();
            $table->string('country', 8)->nullable();
            $table->string('region', 120)->nullable();
            $table->string('user_agent_hash', 64)->nullable();
            $table->boolean('is_bot')->default(false);
            $table->timestamp('created_at')->index();
            $table->index(['page_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qr_scans');
        Schema::dropIfExists('qr_codes');
    }
};
