<?php

declare(strict_types=1);

namespace App\Http\Problems;

/**
 * The closed catalog of error types the API returns. Each one is served as an
 * RFC 9457 problem: {type, title, status, detail, errors}.
 *
 * docs/API.md lists the same catalog between `problem-types` markers, and
 * tests/Feature/Docs/ProblemTypesDocTest.php keeps the two in step.
 */
enum ProblemType: string
{
    case BadRequest = 'bad-request';
    case Validation = 'validation';
    case BarcodeMismatch = 'barcode-mismatch';
    case IdempotencyKeyReused = 'idempotency-key-reused';
    case Unauthenticated = 'unauthenticated';
    case Forbidden = 'forbidden';
    case NotFound = 'not-found';
    case MethodNotAllowed = 'method-not-allowed';
    case CsrfTokenMismatch = 'csrf-token-mismatch';
    case InsufficientStock = 'insufficient-stock';
    case InvalidTransition = 'invalid-transition';
    case StaleDraft = 'stale-draft';
    case CountBelowReserved = 'count-below-reserved';
    case AlreadyClaimed = 'already-claimed';
    case AlreadyReversed = 'already-reversed';
    case AlreadyInvoiced = 'already-invoiced';
    case IdempotencyKeyInUse = 'idempotency-key-in-use';
    case TooManyRequests = 'too-many-requests';
    case HttpError = 'http-error';
    case ServerError = 'server-error';
    case ServiceUnavailable = 'service-unavailable';

    public function status(): int
    {
        return match ($this) {
            self::BadRequest => 400,
            self::Unauthenticated => 401,
            self::Forbidden => 403,
            self::NotFound => 404,
            self::MethodNotAllowed => 405,
            self::CsrfTokenMismatch => 419,
            self::InsufficientStock, self::InvalidTransition, self::StaleDraft,
            self::CountBelowReserved, self::AlreadyClaimed, self::AlreadyReversed, self::AlreadyInvoiced, self::IdempotencyKeyInUse => 409,
            self::Validation, self::BarcodeMismatch, self::IdempotencyKeyReused => 422,
            self::TooManyRequests => 429,
            self::HttpError => 400, // the real status comes from the exception
            self::ServerError => 500,
            self::ServiceUnavailable => 503,
        };
    }

    public function title(): string
    {
        return match ($this) {
            self::BadRequest => 'Bad request',
            self::Validation => 'Validation failed',
            self::BarcodeMismatch => 'Barcode does not match',
            self::IdempotencyKeyReused => 'Idempotency key reused',
            self::Unauthenticated => 'Not logged in',
            self::Forbidden => 'Not allowed',
            self::NotFound => 'Not found',
            self::MethodNotAllowed => 'Method not allowed',
            self::CsrfTokenMismatch => 'Session expired',
            self::InsufficientStock => 'Insufficient stock',
            self::InvalidTransition => 'Invalid status change',
            self::StaleDraft => 'Draft changed elsewhere',
            self::CountBelowReserved => 'Count below reserved stock',
            self::AlreadyClaimed => 'Already claimed',
            self::AlreadyReversed => 'Already reversed',
            self::AlreadyInvoiced => 'Already invoiced',
            self::IdempotencyKeyInUse => 'Request still running',
            self::TooManyRequests => 'Too many requests',
            self::HttpError => 'Request failed',
            self::ServerError => 'Server error',
            self::ServiceUnavailable => 'Service unavailable',
        };
    }

    public function uri(): string
    {
        return rtrim(config()->string('app.url'), '/').'/problems/'.$this->value;
    }

    public static function forStatus(int $status): self
    {
        return match ($status) {
            400 => self::BadRequest,
            401 => self::Unauthenticated,
            403 => self::Forbidden,
            404 => self::NotFound,
            405 => self::MethodNotAllowed,
            419 => self::CsrfTokenMismatch,
            422 => self::Validation,
            429 => self::TooManyRequests,
            503 => self::ServiceUnavailable,
            default => $status >= 500 ? self::ServerError : self::HttpError,
        };
    }
}
