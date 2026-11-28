<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Tests\Fixtures\ProblemDocsController;

it('documents errors in the spec with the problem shape the API sends', function () {
    Route::prefix('api/v1')->middleware('api')->post('_fixture', [ProblemDocsController::class, 'store']);

    $spec = $this->getJson('/docs/api.json')->assertOk()->json();
    $responses = $spec['paths']['/_fixture']['post']['responses'];
    $components = $spec['components']['responses'];

    $resolve = fn (array $r) => isset($r['$ref']) ? $components[basename($r['$ref'])] : $r;

    foreach (['422' => 'validation', '409' => 'insufficient-stock'] as $status => $slug) {
        $response = $resolve($responses[$status]);
        $schema = $response['content']['application/problem+json']['schema'];

        expect($schema['required'])->toBe(['type', 'title', 'status', 'detail', 'errors'])
            ->and($schema['properties']['type']['examples'][0] ?? $schema['properties']['type']['example'] ?? '')->toEndWith("/problems/{$slug}");
    }
});
