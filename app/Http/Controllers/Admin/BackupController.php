<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Backup;
use App\Services\AuditService;
use App\Services\BackupService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class BackupController extends Controller
{
    public function __construct(
        private BackupService $backupService,
        private AuditService $audit,
    ) {}

    public function index(): View
    {
        return view('admin.backups.index', [
            'backups' => Backup::query()->with('creator:id,name')->latest()->limit(30)->get(),
        ]);
    }

    public function store(): RedirectResponse
    {
        $backup = $this->backupService->run(request()->user());
        $this->audit->log('backup.created', Backup::class, $backup->id, 'Создана резервная копия '.$backup->filename);

        if ($backup->status !== 'completed') {
            return back()->with('error', 'Резервная копия не создана: '.$backup->error);
        }

        return back()->with('status', 'Резервная копия создана.');
    }

    public function download(Backup $backup): StreamedResponse|RedirectResponse
    {
        if ($backup->status !== 'completed') {
            return back()->with('error', 'Этот файл ещё не готов.');
        }

        $disk = Storage::disk($backup->disk);
        $path = 'backups/'.$backup->filename;
        if (! $disk->exists($path)) {
            return back()->with('error', 'Файл резервной копии не найден.');
        }

        return $disk->download($path, $backup->filename);
    }

    public function destroy(Backup $backup): RedirectResponse
    {
        Storage::disk($backup->disk)->delete('backups/'.$backup->filename);
        $this->audit->log('backup.deleted', Backup::class, $backup->id, 'Удалена резервная копия '.$backup->filename);
        $backup->delete();

        return back()->with('status', 'Резервная копия удалена.');
    }
}
