<?php

declare(strict_types=1);

namespace App\Actions\Imports;

use App\Domain\Imports\ImportStatus;
use App\Jobs\RunProductImport;
use App\Models\ImportRun;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/** Keeps an uploaded product CSV and queues its import. The worker reads it (ImportProducts). */
final class StartProductImport
{
    public function handle(UploadedFile $file, User $actor): ImportRun
    {
        Gate::forUser($actor)->authorize('create', ImportRun::class);

        $path = $file->storeAs('imports', Str::uuid()->toString().'.csv', 'local');
        if ($path === false) {
            throw new \RuntimeException('The uploaded file could not be stored.');
        }

        $run = ImportRun::query()->create([
            'type' => 'products',
            'file_path' => $path,
            'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
            'status' => ImportStatus::Pending,
            'created_by' => $actor->id,
        ]);
        RunProductImport::dispatch($run->id);

        return $run->refresh();
    }
}
