<?php

declare(strict_types=1);

use App\Auth\Permission;
use App\Auth\Role;
use App\Auth\RolePermissions;
use App\Domain\Orders\OrderStatus;
use App\Domain\Orders\OrderTransitions;
use App\Domain\Transfers\TransferTransitions;

function docTable(string $file, string $marker): string
{
    $doc = (string) file_get_contents(dirname(__DIR__, 4)."/docs/{$file}");
    preg_match("/<!-- {$marker}:start -->(.*)<!-- {$marker}:end -->/s", $doc, $m);

    return $m[1] ?? throw new RuntimeException("{$marker} markers not found");
}

it('matches the permission matrix in docs/RBAC.md', function () {
    $lines = array_values(array_filter(explode("\n", docTable('RBAC.md', 'permission-matrix'))));
    $cells = fn (string $line) => array_map('trim', explode('|', trim($line, '|')));
    $roles = array_slice($cells($lines[0]), 1);
    $documented = [];

    foreach (array_slice($lines, 2) as $line) {
        $row = $cells($line);
        foreach ($roles as $i => $role) {
            $documented[trim($row[0], '`')][$role] = $row[$i + 1] === '✓';
        }
    }

    $coded = [];
    foreach (Permission::cases() as $permission) {
        foreach (Role::cases() as $role) {
            $coded[$permission->value][$role->value] = RolePermissions::allows($role, $permission);
        }
    }

    expect($coded)->toBe($documented);
});

it('matches the transition table in docs/LIFECYCLE.md', function () {
    preg_match_all('/^\| `(\w+)` \| `(\w+)` \| `(\w+)` \|/m', docTable('LIFECYCLE.md', 'transition-table'), $rows, PREG_SET_ORDER);

    expect(array_map(fn (array $t) => [$t[0]->value, $t[1]->value, $t[2]], OrderTransitions::all()))
        ->toBe(array_map(fn (array $r) => array_slice($r, 1), $rows));
});

it('matches the transfer transition table in docs/LIFECYCLE.md', function () {
    preg_match_all('/^\| `(\w+)` \| `(\w+)` \| `(\w+)` \|/m', docTable('LIFECYCLE.md', 'transfer-table'), $rows, PREG_SET_ORDER);

    expect(array_map(fn (array $t) => [$t[0]->value, $t[1]->value, $t[2]], TransferTransitions::all()))
        ->toBe(array_map(fn (array $r) => array_slice($r, 1), $rows));
});

it('refuses a transition the table does not list', function () {
    expect(OrderTransitions::allows(OrderStatus::Draft, OrderStatus::Shipped, 'ShipOrder'))->toBeFalse();
});
