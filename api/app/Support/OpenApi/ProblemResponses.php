<?php

declare(strict_types=1);

namespace App\Support\OpenApi;

use App\Http\Problems\ProblemException;
use App\Http\Problems\ProblemType;
use Dedoc\Scramble\Extensions\ExceptionToResponseExtension;
use Dedoc\Scramble\Support\ExceptionToResponseExtensions\HttpExceptionToResponseExtension;
use Dedoc\Scramble\Support\Generator\Reference;
use Dedoc\Scramble\Support\Generator\Response;
use Dedoc\Scramble\Support\Generator\Schema;
use Dedoc\Scramble\Support\Generator\Types as OpenApi;
use Dedoc\Scramble\Support\Type\ObjectType;
use Dedoc\Scramble\Support\Type\Type;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\RecordsNotFoundException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Documents errors in the spec the way ProblemRenderer actually sends them:
 * application/problem+json with {type, title, status, detail, errors}.
 * Registered after Scramble's own extensions, so it wins for these types.
 */
final class ProblemResponses extends ExceptionToResponseExtension
{
    public function shouldHandle(Type $type): bool
    {
        return $type instanceof ObjectType && $this->problemType($type) !== null;
    }

    public function toResponse(Type $type): ?Response
    {
        if (! $type instanceof ObjectType || ($problem = $this->problemType($type)) === null) {
            return null;
        }

        $errors = (new OpenApi\ObjectType)->setDescription(
            $problem === ProblemType::Validation
                ? 'Each invalid field, with its messages.'
                : 'Details specific to this problem type. Empty when there are none.',
        );

        if ($problem === ProblemType::Validation) {
            $errors->additionalProperties((new OpenApi\ArrayType)->setItems(new OpenApi\StringType));
        }

        $body = (new OpenApi\ObjectType)
            ->addProperty('type', (new OpenApi\StringType)->format('uri')->setDescription('Identifies the problem type; resolves to its description.')->example($problem->uri()))
            ->addProperty('title', (new OpenApi\StringType)->example($problem->title()))
            ->addProperty('status', (new OpenApi\IntegerType)->example($problem->status()))
            ->addProperty('detail', (new OpenApi\StringType)->setDescription('What went wrong, for this request.'))
            ->addProperty('errors', $errors)
            ->setRequired(['type', 'title', 'status', 'detail', 'errors']);

        return Response::make($problem->status())
            ->setDescription($problem->title())
            ->setContent('application/problem+json', Schema::fromType($body));
    }

    public function reference(ObjectType $type): Reference
    {
        return new Reference('responses', 'Problem.'.($this->problemType($type)->value ?? 'unknown'), $this->components);
    }

    private function problemType(ObjectType $type): ?ProblemType
    {
        return match (true) {
            $type->isInstanceOf(ProblemException::class) && is_subclass_of($type->name, ProblemException::class) => $type->name::problemType(),
            $type->isInstanceOf(ValidationException::class) => ProblemType::Validation,
            $type->isInstanceOf(AuthenticationException::class) => ProblemType::Unauthenticated,
            $type->isInstanceOf(AuthorizationException::class),
            $type->isInstanceOf(AccessDeniedHttpException::class) => ProblemType::Forbidden,
            $type->isInstanceOf(RecordsNotFoundException::class),
            $type->isInstanceOf(NotFoundHttpException::class) => ProblemType::NotFound,
            // abort() and throttling: let Scramble infer the status, then use our shape.
            $type->isInstanceOf(HttpException::class) => $this->httpProblemType($type),
            default => null,
        };
    }

    private function httpProblemType(ObjectType $type): ?ProblemType
    {
        $inferred = (new HttpExceptionToResponseExtension($this->infer, $this->openApiTransformer, $this->components))->toResponse($type);

        return is_int($inferred?->code) ? ProblemType::forStatus($inferred->code) : null;
    }
}
