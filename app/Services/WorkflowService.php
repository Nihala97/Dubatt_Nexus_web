<?php

namespace App\Services;

use App\Models\User;
use App\Models\WorkflowLog;
use Illuminate\Support\Collection;

class WorkflowService
{
    /**
     * Record a workflow event.
     */
    public static function recordEvent(
        string $module,
        int $docId,
        ?string $docNo,
        string $action,
        ?string $remarks = null,
        ?int $userId = null
    ): WorkflowLog {
        return WorkflowLog::create([
            'module' => $module,
            'doc_id' => $docId,
            'doc_no' => $docNo,
            'action' => $action,
            'remarks' => $remarks ? trim($remarks) : null,
            'user_id' => $userId ?? auth()->id(),
        ]);
    }

    /**
     * Get timeline history for a document.
     */
    public static function getTimeline(string $module, int $docId): Collection
    {
        return WorkflowLog::with('user:id,name,username,email')
            ->where('module', $module)
            ->where('doc_id', $docId)
            ->orderBy('created_at', 'asc')
            ->get()
            ->map(function ($log) {
                return [
                    'id' => $log->id,
                    'module' => $log->module,
                    'doc_id' => $log->doc_id,
                    'doc_no' => $log->doc_no,
                    'action' => $log->action,
                    'remarks' => $log->remarks,
                    'user_id' => $log->user_id,
                    'user_name' => $log->user?->name ?? 'System',
                    'created_at' => $log->created_at?->toIso8601String(),
                    'created_at_human' => $log->created_at?->diffForHumans(),
                    'created_at_formatted' => $log->created_at?->format('d M Y, h:i A'),
                ];
            });
    }

    /**
     * Check if a user has cancel permission for a module.
     */
    public static function checkCancelPermission(User $user, string $moduleSlug): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        return $user->canAccessModule($moduleSlug, 'can_cancel');
    }
}

