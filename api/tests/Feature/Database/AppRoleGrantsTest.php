<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * The app never connects as the schema owner, and append-only tables can't be
 * changed by the app role (docs/ARCHITECTURE.md, Database roles).
 * Each forbidden statement runs inside a nested transaction (a savepoint), so
 * the failure doesn't abort the test's own transaction on PostgreSQL.
 */

function attempt(Closure $statement): ?QueryException
{
    try {
        DB::transaction($statement);
    } catch (QueryException $e) {
        return $e;
    }

    return null;
}

// Every dialect says "denied" (MySQL/MariaDB: "command denied", PostgreSQL:
// "permission denied", SQL Server: "permission was denied").
expect()->extend('toBePermissionDenied', function () {
    return $this->toBeInstanceOf(QueryException::class)
        ->and($this->value?->getMessage())->toMatch('/denied/i');
});

function insertAuditRow(): int
{
    return (int) DB::table('audit_logs')->insertGetId([
        'action' => 'test.created',
        'subject_type' => 'test',
        'subject_id' => 1,
        'after' => json_encode(['ok' => true]),
    ]);
}

it('connects as the app role, not the owner', function () {
    expect(config('database.connections.'.config('database.app_connection').'.username'))
        ->not->toBe(config('database.connections.owner.username'));
});

it('lets the app role read and insert into audit_logs', function () {
    $id = insertAuditRow();

    expect(DB::table('audit_logs')->where('id', $id)->value('action'))->toBe('test.created');
});

it('stops the app role updating audit_logs', function () {
    $id = insertAuditRow();

    expect(attempt(fn () => DB::table('audit_logs')->where('id', $id)->update(['action' => 'tampered'])))
        ->toBePermissionDenied()
        ->and(DB::table('audit_logs')->where('id', $id)->value('action'))->toBe('test.created');
});

it('stops the app role deleting from audit_logs', function () {
    $id = insertAuditRow();

    expect(attempt(fn () => DB::table('audit_logs')->where('id', $id)->delete()))
        ->toBePermissionDenied()
        ->and(DB::table('audit_logs')->where('id', $id)->exists())->toBeTrue();
});

it('lets the app role update ordinary tables', function () {
    DB::table('cache')->insert(['key' => 'k', 'value' => 'v', 'expiration' => 1]);

    expect(DB::table('cache')->where('key', 'k')->update(['value' => 'w']))->toBe(1);
});

it('stops the app role changing the schema', function () {
    // DDL commits implicitly on MySQL, so try it on a separate app-role
    // connection rather than inside this test's transaction.
    config(['database.connections.app_probe' => config('database.connections.'.config('database.default'))]);
    $schema = DB::connection('app_probe')->getSchemaBuilder();

    try {
        expect(attempt(fn () => $schema->create('intruder', fn (Blueprint $t) => $t->id())))
            ->toBePermissionDenied()
            ->and(Schema::hasTable('intruder'))->toBeFalse();
    } finally {
        DB::purge('app_probe');
    }
});
