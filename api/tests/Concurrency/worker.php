<?php

declare(strict_types=1);

use App\Http\Problems\ProblemException;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Tests\Concurrency\Scenarios;

// One worker of a concurrency test. See Parallel.php.
require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[, $dir, $i, $scenario, $args] = $argv;

if (! str_ends_with((string) DB::connection()->getDatabaseName(), '_test')) {
    fwrite(STDERR, 'Refusing to run against '.DB::connection()->getDatabaseName());
    exit(2);
}

DB::select('select 1 as ok'); // connect before the start signal
touch("{$dir}/ready-{$i}");
for ($n = 0; ! file_exists("{$dir}/go"); $n++) {
    if ($n > 60_000) {
        exit(3);
    }
    usleep(1_000);
    clearstatcache();
}

try {
    $outcome = Scenarios::{$scenario}(...json_decode($args, true, flags: JSON_THROW_ON_ERROR));
    echo is_string($outcome) ? $outcome : 'ok';
} catch (Throwable $e) {
    echo $e instanceof ProblemException ? class_basename($e) : class_basename($e).': '.$e->getMessage();
}
