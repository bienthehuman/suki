<?php

declare(strict_types=1);

namespace App\Support\Audit;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Appends to audit_logs. Call inside the action's transaction. Never pass secrets. */
final class AuditLogger
{
    public function __construct(private readonly Request $request) {}

    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    public function record(string $action, Model $subject, ?User $actor, ?array $before = null, ?array $after = null): void
    {
        $agent = $this->request->userAgent();

        DB::table('audit_logs')->insert([
            'actor_id' => $actor?->id,
            'action' => $action,
            'subject_type' => Str::snake(class_basename($subject)),
            'subject_id' => $subject->getKey(),
            'before' => $before === null ? null : json_encode($before, JSON_THROW_ON_ERROR),
            'after' => $after === null ? null : json_encode($after, JSON_THROW_ON_ERROR),
            'ip' => $this->request->ip(),
            // mb_scrub: PostgreSQL rejects invalid UTF-8, and this header is client-controlled.
            'user_agent' => $agent === null ? null : Str::limit(mb_scrub($agent, 'UTF-8'), 500, ''),
            'created_at' => now(),
        ]);
    }
}
