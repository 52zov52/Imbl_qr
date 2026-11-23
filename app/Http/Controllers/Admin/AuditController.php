<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class AuditController extends Controller
{
    public function index(Request $request): View
    {
        $action = trim((string) $request->input('action'));
        $logs = AuditLog::query()
            ->with('user:id,name,display_name,email')
            ->when($action !== '', fn ($builder) => $builder->where('action', 'like', '%'.$action.'%'))
            ->latest()
            ->paginate(30)
            ->withQueryString();

        return view('admin.audit.index', [
            'logs' => $logs,
            'filters' => ['action' => $action],
        ]);
    }
}
