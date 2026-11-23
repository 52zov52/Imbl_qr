<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\BackupService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

final class CreateBackup implements ShouldQueue
{
    use Queueable;

    public function __construct(public ?int $userId = null, public bool $includeMedia = true) {}

    public function handle(BackupService $backupService): void
    {
        $user = $this->userId !== null ? User::query()->find($this->userId) : null;

        $backupService->run($user, $this->includeMedia);
    }
}
