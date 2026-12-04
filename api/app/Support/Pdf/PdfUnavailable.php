<?php

declare(strict_types=1);

namespace App\Support\Pdf;

use App\Http\Problems\ProblemException;
use App\Http\Problems\ProblemType;

/** The PDF renderer didn't answer, or answered with an error. Nothing was lost; try again. */
final class PdfUnavailable extends ProblemException
{
    public function __construct()
    {
        parent::__construct("The PDF couldn't be made just now. Try again in a minute.");
    }

    public static function problemType(): ProblemType
    {
        return ProblemType::ServiceUnavailable;
    }
}
