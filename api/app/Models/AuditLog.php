<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One audited action, append-only: the database refuses updates and deletes (docs/ARCHITECTURE.md).
 * Written by AuditLogger; read here.
 *
 * @property int $id
 * @property int|null $actor_id
 * @property string $action
 * @property string $subject_type snake_case class name: order, pick_list, invoice, order_return, ...
 * @property int|null $subject_id
 * @property array<string, mixed>|null $before
 * @property array<string, mixed>|null $after
 * @property string|null $ip
 * @property string|null $user_agent
 * @property Carbon $created_at
 * @property-read User|null $actor
 */
class AuditLog extends Model
{
    public const null UPDATED_AT = null;

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['actor_id' => 'integer', 'subject_id' => 'integer', 'before' => 'array', 'after' => 'array', 'created_at' => 'datetime'];
    }
}
