<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Imports\StartProductImport;
use App\Http\Controllers\Controller;
use App\Http\Pagination\CursorPage;
use App\Http\Requests\Imports\ImportProductsRequest;
use App\Http\Requests\Imports\ListImportsRequest;
use App\Http\Resources\ImportRunResource;
use App\Models\ImportRun;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ImportController extends Controller
{
    /**
     * Import products from a CSV (admins).
     *
     * A header row names the columns `sku`, `barcode`, `name`, `unit`, `base_price` (pesos, like 283.20) and `reorder_point`, in any order. Each row adds a product, or updates the one with its SKU. The import is queued: follow it with `GET /imports/{id}`.
     *
     * @status 202
     */
    public function storeProducts(ImportProductsRequest $request, StartProductImport $start): JsonResponse
    {
        $file = $request->file('file');
        assert($file instanceof UploadedFile);

        return (new ImportRunResource($start->handle($file, $this->actor($request))->load('creator')))->response()->setStatusCode(202);
    }

    /**
     * Imports, newest first (admins).
     *
     * @response array{data: list<ImportRunResource>, meta: array{next_cursor: string|null, prev_cursor: string|null, limit: int}}
     */
    public function index(ListImportsRequest $request): JsonResponse
    {
        return CursorPage::respond($request, ImportRun::query()->with('creator')->orderByDesc('id'), ImportRunResource::class);
    }

    /**
     * One import and how far it got (admins).
     *
     * @throws AuthorizationException
     * @throws ModelNotFoundException
     */
    public function show(int $importRun): ImportRunResource
    {
        Gate::authorize('viewAny', ImportRun::class);

        return new ImportRunResource(ImportRun::query()->with('creator')->findOrFail($importRun));
    }

    /**
     * The rows an import skipped, as CSV: the line, what was wrong, and the row as it was (admins). 404 when no row failed.
     *
     * @throws AuthorizationException
     * @throws ModelNotFoundException
     */
    public function errors(int $importRun): StreamedResponse
    {
        Gate::authorize('viewAny', ImportRun::class);
        $run = ImportRun::query()->whereNotNull('error_report_path')->findOrFail($importRun);

        return Storage::disk('local')->download((string) $run->error_report_path, "import-{$run->id}-errors.csv", [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store',
        ]);
    }
}
