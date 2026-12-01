<?php

declare(strict_types=1);

namespace Tests\Concurrency;

use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Runs scenarios in real, separate PHP processes, each with its own database
 * connection, released together. In-process tests run one request at a time and
 * can't show a race.
 */
final class Parallel
{
    /**
     * @param  list<array{string, array<int, mixed>}>  $jobs  scenario name and arguments
     * @return list<string> each worker's outcome: "ok" or the exception's short class name
     */
    public static function run(array $jobs): array
    {
        $connection = config('database.connections.'.config('database.app_connection'));
        $dir = sys_get_temp_dir().'/suki-'.bin2hex(random_bytes(6));
        mkdir($dir);
        $env = ['APP_ENV' => 'testing', 'DB_CONNECTION' => config('database.app_connection'), 'DB_DATABASE' => $connection['database'], 'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array', 'QUEUE_CONNECTION' => 'sync'];
        $processes = [];

        foreach ($jobs as $i => [$scenario, $args]) {
            $processes[$i] = new Process([PHP_BINARY, __DIR__.'/worker.php', $dir, (string) $i, $scenario, json_encode($args, JSON_THROW_ON_ERROR)], base_path(), $env, timeout: 90);
            $processes[$i]->start();
        }

        $deadline = microtime(true) + 60;
        while (count(glob("{$dir}/ready-*") ?: []) < count($jobs)) {
            $dead = array_filter($processes, fn (Process $p) => ! $p->isRunning());
            if ($dead !== [] || microtime(true) > $deadline) {
                throw new RuntimeException('A worker never got ready: '.implode("\n", array_map(fn (Process $p) => $p->getOutput().$p->getErrorOutput(), $dead)));
            }
            usleep(5_000);
        }
        touch("{$dir}/go");

        $outcomes = [];
        foreach ($processes as $process) {
            $process->wait();
            $outcomes[] = $process->isSuccessful() ? trim($process->getOutput()) : 'CRASH '.$process->getOutput().$process->getErrorOutput();
        }

        array_map(unlink(...), glob("{$dir}/*") ?: []);
        rmdir($dir);

        return $outcomes;
    }
}
