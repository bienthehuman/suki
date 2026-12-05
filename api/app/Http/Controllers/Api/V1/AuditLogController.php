<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Pagination\CursorPage;
use App\Http\Requests\Audit\ListAuditLogsRequest;
use App\Http\Resources\AuditLogResource;
use App\Models\AuditLog;
use Illuminate\Http\JsonResponse;

final class AuditLogController extends Controller
{
    /**
     * The audit log, newest first. Admins.
     *
     * Filter by `subject_type` and `subject_id` (one record), `actor_id` (who did it), or `action`:
     * an exact action like `order.cancelled`, or one kind of record's, like `order.`.
     *
     * @response array{data: list<AuditLogResource>, meta: array{next_cursor: string|null, prev_cursor: string|null, limit: int}}
     */
    public function index(ListAuditLogsRequest $request): JsonResponse
    {
        $logs = AuditLog::query()->with('actor')->orderByDesc('id');
        foreach (['subject_type', 'subject_id', 'actor_id'] as $filter) {
            if ($request->has($filter)) {
                $logs->where($filter, $request->input($filter));
            }
        }
        if ($request->has('action')) {
            $action = $request->string('action')->toString();
            // In LIKE, `_` matches any one character; harmless here, as actions are a fixed set of words.
            str_ends_with($action, '.') ? $logs->where('action', 'like', $action.'%') : $logs->where('action', $action);
        }

        return CursorPage::respond($request, $logs, AuditLogResource::class);
    }
}
