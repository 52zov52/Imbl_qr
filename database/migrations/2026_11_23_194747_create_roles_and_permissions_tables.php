<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $table): void {
            $table->string('id', 32)->primary();
            $table->string('name');
            $table->text('description')->nullable();
            $table->timestamps();
        });

        Schema::create('permissions', function (Blueprint $table): void {
            $table->string('id', 64)->primary();
            $table->string('name');
            $table->string('group')->nullable();
            $table->timestamps();
        });

        Schema::create('permission_role', function (Blueprint $table): void {
            $table->string('role_id', 32);
            $table->string('permission_id', 64);
            $table->primary(['role_id', 'permission_id']);
            $table->foreign('role_id')->references('id')->on('roles')->cascadeOnDelete();
            $table->foreign('permission_id')->references('id')->on('permissions')->cascadeOnDelete();
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->string('role', 32)->default('admin')->after('email');
            $table->boolean('must_change_password')->default(false)->after('password');
            $table->timestamp('blocked_at')->nullable()->after('must_change_password');
            $table->timestamp('last_login_at')->nullable()->after('blocked_at');
            $table->string('display_name', 120)->nullable()->after('name');
            $table->index(['role', 'blocked_at']);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropIndex(['role', 'blocked_at']);
            $table->dropColumn(['role', 'must_change_password', 'blocked_at', 'last_login_at', 'display_name']);
        });

        Schema::dropIfExists('permission_role');
        Schema::dropIfExists('permissions');
        Schema::dropIfExists('roles');
    }
};
