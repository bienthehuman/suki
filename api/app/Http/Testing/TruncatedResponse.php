<?php

declare(strict_types=1);

namespace App\Http\Testing;

use Symfony\Component\HttpFoundation\Response;

/**
 * Promises a longer body than it sends, then the server closes the connection. HTTP clients
 * report that as a network failure (curl: "transfer closed with outstanding read data
 * remaining"; .NET: "The response ended prematurely"), which is the point. See DropResponse.
 */
final class TruncatedResponse extends Response
{
    public static function from(Response $original): self
    {
        $body = (string) $original->getContent();
        $self = new self($body, $original->getStatusCode(), $original->headers->all());
        $self->headers->set('Content-Length', (string) (strlen($body) + 1));

        return $self;
    }

    /** The bytes actually sent: the first half of the body. */
    public function sentContent(): string
    {
        $body = (string) $this->getContent();

        return substr($body, 0, intdiv(strlen($body), 2));
    }

    public function sendContent(): static
    {
        echo $this->sentContent();

        return $this;
    }
}
