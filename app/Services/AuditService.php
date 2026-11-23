<?php

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Http\Request;

final class AuditService
{
    public function __construct(private Request $request) {}

    public function log(
        string $action,
        ?string $subjectType = null,
        ?int $subjectId = null,
        ?string $description = null,
        array $metadata = [],
    ): AuditLog {
        return AuditLog::create([
            'user_id' => auth()->id(),
            'action' => $action,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'description' => $description,
            'metadata' => $metadata === [] ? null : $metadata,
            'ip_hash' => hash('sha256', ($this->request->ip() ?? '').config('app.key')),
        ]);
    }
}
