<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Imports\ImportStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One uploaded CSV and what came of it (test 11).
 *
 * @property int $id
 * @property string $type what the rows are: products
 * @property string $file_path on the local disk
 * @property string|null $original_name
 * @property ImportStatus $status
 * @property int $total_rows
 * @property int $imported_rows
 * @property int $failed_rows
 * @property string|null $error_report_path on the local disk, when rows failed
 * @property string|null $error why a failed run stopped
 * @property int $created_by
 * @property Carbon|null $started_at
 * @property Carbon|null $finished_at
 * @property Carbon $created_at
 * @property-read User $creator
 */
#[Fillable(['type', 'file_path', 'original_name', 'status', 'created_by'])]
class ImportRun extends Model
{
    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => ImportStatus::class,
            'total_rows' => 'integer',
            'imported_rows' => 'integer',
            'failed_rows' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }
}
