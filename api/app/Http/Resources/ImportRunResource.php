<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\ImportRun;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An import and how far it got. `has_error_report` says whether `GET /imports/{id}/errors` has rows to give.
 *
 * @mixin ImportRun
 */
final class ImportRunResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'file_name' => $this->original_name,
            'status' => $this->status,
            'total_rows' => $this->total_rows,
            'imported_rows' => $this->imported_rows,
            'failed_rows' => $this->failed_rows,
            'has_error_report' => $this->error_report_path !== null,
            /** @var string|null Why a failed run stopped. */
            'error' => $this->error,
            'created_by' => $this->created_by,
            'created_by_name' => $this->creator->name,
            'created_at' => $this->created_at->toIso8601ZuluString(),
            'started_at' => $this->started_at?->toIso8601ZuluString(),
            'finished_at' => $this->finished_at?->toIso8601ZuluString(),
        ];
    }
}
