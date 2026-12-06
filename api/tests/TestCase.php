<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

abstract class TestCase extends BaseTestCase
{
    /** Whether POSTs get a fresh Idempotency-Key, as the clients send one (docs/API.md). */
    private bool $idempotencyKeys = true;

    /** For tests of the Idempotency-Key header itself: send only the headers the test sets. */
    protected function withoutIdempotencyKeys(): static
    {
        $this->idempotencyKeys = false;

        return $this;
    }

    /**
     * @param  array<mixed>  $parameters
     * @param  array<mixed>  $cookies
     * @param  array<mixed>  $files
     * @param  array<mixed>  $server
     * @return TestResponse<Response>
     */
    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        if ($this->idempotencyKeys && strtoupper($method) === 'POST' && ! isset($server['HTTP_IDEMPOTENCY_KEY'])) {
            $server['HTTP_IDEMPOTENCY_KEY'] = (string) Str::uuid();
        }

        return parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
    }
}
