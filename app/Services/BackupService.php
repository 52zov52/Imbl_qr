<?php

namespace App\Services;

use App\Models\Backup;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;
use ZipArchive;

final class BackupService
{
    public function run(?User $user = null, bool $includeMedia = true): Backup
    {
        $backup = Backup::create([
            'filename' => 'backup-'.now()->format('Y-m-d_His').'.zip',
            'disk' => (string) config('services.backup.disk', 'backups'),
            'status' => 'running',
            'created_by' => $user?->id,
        ]);

        $disk = Storage::disk($backup->disk);
        $disk->makeDirectory('backups');
        $temp = tempnam(sys_get_temp_dir(), 'qrbackup');
        if ($temp === false) {
            $backup->status = 'failed';
            $backup->error = 'Не удалось создать временный файл';
            $backup->save();

            return $backup;
        }

        try {
            $zip = new ZipArchive;
            if ($zip->open($temp, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new \RuntimeException('Не удалось открыть ZIP-архив');
            }

            $dump = $this->databaseDump();
            $zip->addFromString('database.sql', $dump);

            $settings = DB::table('system_settings')->get()->toArray();
            $zip->addFromString('system-settings.json', json_encode($settings, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
            $zip->addFromString('manifest.json', json_encode([
                'created_at' => now()->toIso8601String(),
                'app_version' => config('app.version', '1.0.0'),
                'include_media' => $includeMedia,
                'tables' => $this->tableNames(),
            ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

            if ($includeMedia) {
                $mediaDisk = Storage::disk((string) config('services.media.disk', 'public'));
                foreach ($mediaDisk->allFiles('media') as $path) {
                    $zip->addFromString('media/'.$path, $mediaDisk->get($path));
                }
            }

            $zip->close();
            $relativePath = 'backups/'.$backup->filename;
            $disk->put($relativePath, file_get_contents($temp), 'private');

            $backup->status = 'completed';
            $backup->size_bytes = filesize($temp) ?: 0;
            $backup->finished_at = now();
            $backup->save();
        } catch (\Throwable $exception) {
            report($exception);
            $backup->status = 'failed';
            $backup->error = mb_substr($exception->getMessage(), 0, 1000);
            $backup->finished_at = now();
            $backup->save();
        } finally {
            @unlink($temp);
        }

        return $backup;
    }

    /** @return array<int, string> */
    private function tableNames(): array
    {
        $rows = match (DB::connection()->getDriverName()) {
            'sqlite' => DB::select("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name"),
            'mysql', 'mariadb' => DB::select('SHOW TABLES'),
            default => [],
        };

        return collect($rows)
            ->map(static function (object $row): string {
                $values = array_values((array) $row);

                return (string) ($values[0] ?? '');
            })
            ->filter()
            ->values()
            ->all();
    }

    private function sqliteDump(): string
    {
        $connection = DB::connection();
        $pdo = $connection->getPdo();
        $tables = $connection->select("SELECT name, sql FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name");

        $lines = ['PRAGMA foreign_keys=OFF;', 'BEGIN TRANSACTION;', ''];

        foreach ($tables as $table) {
            $name = (string) $table->name;
            if (preg_match('/^[A-Za-z0-9_]+$/', $name) !== 1) {
                continue;
            }

            $lines[] = '-- Table: '.$name;
            $lines[] = 'DROP TABLE IF EXISTS "'.$name.'";';
            $lines[] = (string) $table->sql.';';

            foreach ($connection->select('SELECT * FROM "'.$name.'"') as $row) {
                $values = array_map(
                    static fn (mixed $value): string => $value === null ? 'NULL' : $pdo->quote((string) $value),
                    array_values((array) $row),
                );
                $lines[] = 'INSERT INTO "'.$name.'" VALUES ('.implode(', ', $values).');';
            }

            $lines[] = '';
        }

        $lines[] = 'COMMIT;';

        return implode(PHP_EOL, $lines).PHP_EOL;
    }

    private function databaseDump(): string
    {
        $connection = config('database.default');

        if ($connection === 'sqlite') {
            return $this->sqliteDump();
        }

        $host = (string) config('database.connections.mysql.host');
        $port = (string) config('database.connections.mysql.port');
        $database = (string) config('database.connections.mysql.database');
        $username = (string) config('database.connections.mysql.username');
        $password = (string) config('database.connections.mysql.password');

        $command = ['mysqldump', '--host='.$host, '--port='.$port, '--user='.$username, $database];
        if ($password !== '') {
            $command[] = '--password='.$password;
        }

        $process = new Process($command);
        $process->setTimeout(600);
        $process->run();

        if (! $process->isSuccessful()) {
            throw new \RuntimeException(mb_substr($process->getErrorOutput(), 0, 500));
        }

        return $process->getOutput();
    }
}
