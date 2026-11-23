<?php

namespace App\Console\Commands;

use App\Services\BackupService;
use Illuminate\Console\Command;

final class BackupRun extends Command
{
    protected $signature = 'backup:run {--no-media}';

    protected $description = 'Create a full application backup';

    public function handle(BackupService $service): int
    {
        $backup = $service->run(null, ! $this->option('no-media'));

        if ($backup->status !== 'completed') {
            $this->error('Резервная копия не создана: '.$backup->error);

            return self::FAILURE;
        }

        $this->info('Резервная копия создана: '.$backup->filename.' ('.$backup->size_bytes.' байт)');

        return self::SUCCESS;
    }
}
