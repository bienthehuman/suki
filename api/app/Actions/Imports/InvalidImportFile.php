<?php

declare(strict_types=1);

namespace App\Actions\Imports;

use RuntimeException;

/** The file can't be read as a product CSV at all: the run fails, with this message for the admin. */
final class InvalidImportFile extends RuntimeException {}
