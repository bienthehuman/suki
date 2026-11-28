<?php

declare(strict_types=1);

namespace Tests\Fixtures;

use App\Http\Problems\ProblemException;
use App\Http\Problems\ProblemType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** A controller that only exists so the spec generator has errors to document. */
final class ProblemDocsController
{
    public function store(Request $request): JsonResponse
    {
        $request->validate(['qty' => ['required', 'integer']]);

        if ($request->integer('qty') > 5) {
            throw new FixtureShortStock;
        }

        return response()->json(['ok' => true]);
    }
}

final class FixtureShortStock extends ProblemException
{
    public static function problemType(): ProblemType
    {
        return ProblemType::InsufficientStock;
    }
}
