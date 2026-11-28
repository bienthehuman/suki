<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

final class MetaController extends Controller
{
    /**
     * API information.
     *
     * Name and version of this API, and where its reference lives.
     *
     * @unauthenticated
     */
    public function __invoke(): JsonResponse
    {
        return response()->json([
            /** @example Suki */
            'name' => config()->string('app.name'),
            /** @example 0.1.0 */
            'version' => config()->string('scramble.info.version'),
            /** @example http://localhost:8280/docs/api */
            'docs' => url('/docs/api'),
        ]);
    }
}
