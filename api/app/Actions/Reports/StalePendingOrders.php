<?php

declare(strict_types=1);

namespace App\Actions\Reports;

use App\Auth\Permission;
use App\Domain\Orders\OrderStatus;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Orders waiting for credit approval longer than a number of hours, oldest first. Their
 * stock stays reserved while they wait (ADR 0002), so each row says how much.
 */
final class StalePendingOrders
{
    /** @return list<array{id: int, number: string, customer_id: int, customer_name: string, customer_on_hold: bool, total: int, lines: int, units: int, submitted_at: CarbonImmutable, waiting_hours: int}> */
    public function handle(int $hours, User $actor): array
    {
        Gate::forUser($actor)->authorize(Permission::ReportsView->value);

        $now = CarbonImmutable::now();
        $orders = DB::table('orders')
            ->join('customers', 'customers.id', '=', 'orders.customer_id')
            ->where('orders.status', OrderStatus::PendingApproval->value)
            ->where('orders.submitted_at', '<=', $now->subHours($hours))
            ->orderBy('orders.submitted_at')->orderBy('orders.id')
            ->get(['orders.id', 'orders.number', 'orders.customer_id', 'customers.name', 'customers.is_on_hold', 'orders.total', 'orders.submitted_at']);

        $lines = DB::table('order_lines')->whereIn('order_id', $orders->pluck('id'))->groupBy('order_id')
            ->select('order_id')->selectRaw('COUNT(*) as line_count, SUM(qty) as units')->get()->keyBy('order_id');

        return array_values(array_map(function (object $o) use ($lines, $now): array {
            $submitted = CarbonImmutable::parse((string) $o->submitted_at, 'UTC');
            $l = $lines->get($o->id);

            return [
                'id' => (int) $o->id,
                'number' => (string) $o->number,
                'customer_id' => (int) $o->customer_id,
                'customer_name' => (string) $o->name,
                'customer_on_hold' => (bool) $o->is_on_hold,
                'total' => (int) $o->total,
                'lines' => (int) ($l->line_count ?? 0),
                'units' => (int) ($l->units ?? 0),
                'submitted_at' => $submitted,
                'waiting_hours' => (int) floor($submitted->diffInHours($now)),
            ];
        }, $orders->all()));
    }
}
