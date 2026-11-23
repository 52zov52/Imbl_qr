<?php

namespace Tests\Feature;

use App\Models\Backup;
use App\Models\User;
use App\UserRole;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class BackupTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_admin_role_cannot_create_a_backup(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);

        $this->actingAs($admin)->post(route('admin.backups.store'))->assertForbidden();
        $this->assertDatabaseCount('backups', 0);
    }

    public function test_super_admin_can_create_download_and_delete_a_backup(): void
    {
        Storage::fake('backups');
        Storage::fake('public');
        $superAdmin = User::factory()->superAdmin()->create();

        $this->actingAs($superAdmin)->post(route('admin.backups.store'))
            ->assertRedirect();

        $backup = Backup::query()->firstOrFail();
        $this->assertSame('completed', $backup->status);
        Storage::disk('backups')->assertExists('backups/'.$backup->filename);

        $this->actingAs($superAdmin)->get(route('admin.backups.download', $backup))
            ->assertOk();

        $this->actingAs($superAdmin)->delete(route('admin.backups.destroy', $backup))
            ->assertRedirect();
        Storage::disk('backups')->assertMissing('backups/'.$backup->filename);
        $this->assertModelMissing($backup);
    }

    public function test_scheduled_backup_command_completes_without_media(): void
    {
        Storage::fake('backups');
        Storage::fake('public');

        $this->artisan('backup:run', ['--no-media' => true])
            ->assertSuccessful();

        $this->assertSame('completed', Backup::query()->firstOrFail()->status);
    }
}
