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

it('documents every error of every endpoint as a problem', function () {
    $spec = $this->getJson('/docs/api.json')->assertOk()->json();
    $checked = 0;

    foreach ($spec['paths'] as $path => $operations) {
        foreach ($operations as $method => $operation) {
            foreach ($operation['responses'] ?? [] as $status => $response) {
                if ((int) $status < 400) {
                    continue;
                }
                $response = isset($response['$ref']) ? $spec['components']['responses'][basename($response['$ref'])] : $response;
                expect(array_keys($response['content']))->toBe(['application/problem+json'], "{$method} {$path} {$status}");
                $checked++;
            }
        }
    }

    expect($checked)->toBeGreaterThan(5);
});

it('documents permissions as a plain list, so adding one never breaks a client', function () {
    expect($this->getJson('/docs/api.json')->json('components.schemas.UserResource.properties.permissions'))
        ->toBe(['type' => 'array', 'items' => ['$ref' => '#/components/schemas/Permission']]);
});
