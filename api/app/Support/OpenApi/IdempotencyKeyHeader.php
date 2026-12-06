<?php

declare(strict_types=1);

namespace App\Support\OpenApi;

use App\Http\Middleware\Idempotent;
use Dedoc\Scramble\Extensions\OperationExtension;
use Dedoc\Scramble\Support\Generator\Operation;
use Dedoc\Scramble\Support\Generator\Parameter;
use Dedoc\Scramble\Support\Generator\Schema;
use Dedoc\Scramble\Support\Generator\Types\StringType;
use Dedoc\Scramble\Support\RouteInfo;

/** Documents the Idempotency-Key header on every route behind the Idempotent middleware. */
final class IdempotencyKeyHeader extends OperationExtension
{
    public function handle(Operation $operation, RouteInfo $routeInfo): void
    {
        if (! in_array(Idempotent::class, $routeInfo->route->gatherMiddleware(), true)) {
            return;
        }

        $operation->addParameters([
            Parameter::make(Idempotent::HEADER, 'header')
                ->required(true)
                ->description('A UUID, new for each action and the same for its retries. A retry replays the first response, with `Idempotent-Replayed: true`.')
                ->setSchema(Schema::fromType((new StringType)->format('uuid'))),
        ]);
    }
}
