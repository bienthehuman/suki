<?php

declare(strict_types=1);

/*
 * Line coverage of api/app/Actions from a Clover report: where the business rules live
 * (docs/ARCHITECTURE.md). Prints a table, adds it to the GitHub job summary when there is one,
 * and fails below the floor.
 *
 *   php scripts/actions-coverage.php <clover.xml> <floor percent>
 */

[, $clover, $floor] = $argv + [null, null, '0'];
if (! is_string($clover) || ! is_file($clover)) {
    fwrite(STDERR, "Usage: php scripts/actions-coverage.php <clover.xml> <floor percent>\n");
    exit(2);
}

$xml = simplexml_load_file($clover);
if ($xml === false) {
    fwrite(STDERR, "Can't read {$clover}.\n");
    exit(2);
}

$folders = [];
foreach ($xml->xpath('//file') ?: [] as $file) {
    $path = (string) $file['name'];
    if (! preg_match('#/app/Actions/([^/]+)/#', $path, $m)) {
        continue;
    }
    $metrics = $file->metrics;
    $folders[$m[1]] ??= [0, 0];
    $folders[$m[1]][0] += (int) $metrics['coveredstatements'];
    $folders[$m[1]][1] += (int) $metrics['statements'];
}
ksort($folders);

$covered = array_sum(array_column($folders, 0));
$total = array_sum(array_column($folders, 1));
if ($total === 0) {
    fwrite(STDERR, "No app/Actions files in {$clover}.\n");
    exit(2);
}
$percent = fn (int $c, int $t): string => $t === 0 ? '–' : number_format(100 * $c / $t, 1).'%';

$rows = ['| Actions | Lines covered | Coverage |', '| --- | ---: | ---: |'];
foreach ($folders as $folder => [$c, $t]) {
    $rows[] = "| {$folder} | {$c} of {$t} | {$percent($c, $t)} |";
}
$rows[] = "| **All** | **{$covered} of {$total}** | **{$percent($covered, $total)}** |";
$table = implode("\n", $rows)."\n";

echo $table;
$summary = getenv('GITHUB_STEP_SUMMARY');
if (is_string($summary) && $summary !== '') {
    file_put_contents($summary, "### Coverage of `app/Actions`\n\n{$table}\nThe floor is {$floor}%.\n", FILE_APPEND);
}

if (100 * $covered / $total < (float) $floor) {
    fwrite(STDERR, "app/Actions coverage {$percent($covered, $total)} is below the {$floor}% floor.\n");
    exit(1);
}
