<?php

declare(strict_types=1);

use App\Http\Problems\ProblemType;

/*
 * docs/API.md is the source of truth for the error catalog. The table between
 * the problem-types markers must list exactly the ProblemType cases, with the
 * same status and title.
 */
it('matches the problem-types table in docs/API.md', function () {
    $doc = (string) file_get_contents(dirname(__DIR__, 4).'/docs/API.md');
    preg_match('/<!-- problem-types:start -->(.*)<!-- problem-types:end -->/s', $doc, $block);
    expect($block)->not->toBeEmpty();

    preg_match_all('/^\| `([a-z-]+)` \| (\S+) \| ([^|]+?) \|/m', $block[1], $rows, PREG_SET_ORDER);
    $documented = collect($rows)->mapWithKeys(fn (array $r) => [$r[1] => [$r[2], $r[3]]])->all();

    $coded = collect(ProblemType::cases())->mapWithKeys(fn (ProblemType $t) => [
        $t->value => [$t === ProblemType::HttpError ? '4xx' : (string) $t->status(), $t->title()],
    ])->all();

    ksort($documented);
    ksort($coded);
    expect($documented)->toBe($coded);
});
