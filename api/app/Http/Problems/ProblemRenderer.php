<?php

declare(strict_types=1);

namespace App\Http\Problems;

use App\Http\Middleware\RequestId;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\RecordsNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Exceptions\BackedEnumCaseNotFoundException;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Exception\RequestExceptionInterface;
use Symfony\Component\HttpFoundation\Exception\SuspiciousOperationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Turns any exception into the API's one error shape (docs/API.md, Errors).
 * It runs before Laravel's own exception conversion, so it maps the framework
 * exceptions Laravel would otherwise turn into 404/419/400 itself.
 * Records outside the caller's scope surface as not-found, never forbidden.
 */
final class ProblemRenderer
{
    public function render(Throwable $e): JsonResponse
    {
        $headers = $e instanceof HttpExceptionInterface ? $e->getHeaders() : [];

        [$type, $status, $detail, $errors] = match (true) {
            $e instanceof ProblemException => [$e::problemType(), $e::problemType()->status(), $e->getMessage(), $e->errors],
            $e instanceof ValidationException => [ProblemType::Validation, 422, $e->getMessage(), $e->errors()],
            $e instanceof AuthenticationException => [ProblemType::Unauthenticated, 401, 'Log in to continue.', []],
            $e instanceof AuthorizationException && $e->status() === 404 => $this->notFound(),
            $e instanceof AuthorizationException => [ProblemType::Forbidden, 403, 'You are not allowed to do this.', []],
            $e instanceof RecordsNotFoundException,
            $e instanceof BackedEnumCaseNotFoundException,
            $e instanceof SuspiciousOperationException => $this->notFound(),
            $e instanceof TokenMismatchException => [ProblemType::CsrfTokenMismatch, 419, 'Refresh the page and try again.', []],
            $e instanceof RequestExceptionInterface => [ProblemType::BadRequest, 400, 'The request could not be read.', []],
            $e instanceof HttpExceptionInterface => $this->http($e),
            default => [ProblemType::ServerError, 500, $this->serverErrorDetail($e), []],
        };

        $body = [
            'type' => $type->uri(),
            'title' => $type->title(),
            'status' => $status,
            'detail' => $detail,
            'errors' => $errors === [] ? (object) [] : $errors,
        ];

        // A server error names its request, so a client can show it and it can be found in the log (D35).
        if ($status >= 500 && ($id = RequestId::current()) !== null) {
            $body['instance'] = 'urn:uuid:'.$id;
        }

        if ($status >= 500 && config()->boolean('app.debug')) {
            $body['debug'] = ['exception' => $e::class, 'message' => $e->getMessage(), 'file' => $e->getFile(), 'line' => $e->getLine()];
        }

        return new JsonResponse($body, $status, [...$headers, 'Content-Type' => 'application/problem+json']);
    }

    /** @return array{ProblemType, int, string, array<string, mixed>} */
    private function notFound(): array
    {
        return [ProblemType::NotFound, 404, 'No such resource.', []];
    }

    /** @return array{ProblemType, int, string, array<string, mixed>} */
    private function http(HttpExceptionInterface $e): array
    {
        $status = $e->getStatusCode();
        $type = ProblemType::forStatus($status);

        $detail = match ($type) {
            ProblemType::NotFound => 'No such resource.',
            ProblemType::MethodNotAllowed => 'This endpoint does not accept that method.',
            ProblemType::TooManyRequests => 'Slow down and try again shortly.',
            ProblemType::ServerError => $this->serverErrorDetail($e),
            default => $e->getMessage() !== '' ? $e->getMessage() : $type->title(),
        };

        return [$type, $status, $detail, []];
    }

    private function serverErrorDetail(Throwable $e): string
    {
        return config()->boolean('app.debug') ? $e->getMessage() : 'Something went wrong on our side.';
    }
}
