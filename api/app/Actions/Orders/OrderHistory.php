<?php

declare(strict_types=1);

namespace App\Actions\Orders;

use App\Auth\Permission;
use App\Auth\Role;
use App\Models\AuditLog;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\OrderReturn;
use App\Models\PickList;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * An order's story, read from the audit log: its own moves, and its pick list's, invoices' and
 * returns'. Curated, never the raw rows: a submit's row holds the customer's exposure and limit.
 *
 * - Customers see staff by role, not name, and nothing about picking or returns.
 * - Return events are for those who handle returns (sales managers) and admins.
 * - Line-by-line picks are left out: the order's own moves already say when picking began and ended.
 */
final class OrderHistory
{
    public function __construct(private readonly OrderAccess $access) {}

    /** @return list<array{id: int, at: string, action: string, actor_name: string|null, actor_role: string|null, from: string|null, to: string|null, reason: string|null, reference: string|null}> */
    public function handle(int $orderId, User $viewer): array
    {
        $order = $this->access->find($viewer, $orderId, 'view');
        $customer = $viewer->role === Role::Customer;
        $returns = ! $customer && ($viewer->hasPermission(Permission::ReturnsApprove) || $viewer->hasPermission(Permission::AuditView));

        $string = fn (mixed $v): string => is_scalar($v) ? (string) $v : '';
        /** @var array<int, string> $invoices */
        $invoices = Invoice::query()->where('order_id', $order->id)->pluck('number', 'id')->map($string)->all();
        $lists = $customer ? [] : PickList::query()->where('order_id', $order->id)->pluck('id')->all();
        /** @var array<int, string> $orderReturns */
        $orderReturns = $returns ? OrderReturn::query()->where('order_id', $order->id)->pluck('number', 'id')->map($string)->all() : [];

        $rows = AuditLog::query()->with('actor')
            ->where(function (Builder $q) use ($order, $invoices, $lists, $orderReturns): void {
                $q->where(fn (Builder $o) => $o->where('subject_type', 'order')->where('subject_id', $order->id));
                foreach (['invoice' => array_keys($invoices), 'pick_list' => $lists, 'order_return' => array_keys($orderReturns)] as $type => $ids) {
                    if ($ids !== []) {
                        $q->orWhere(fn (Builder $o) => $o->where('subject_type', $type)->whereIn('subject_id', $ids));
                    }
                }
            })
            ->orderBy('id')->get();

        /** @var array<int, string> $names */
        $names = User::query()->whereIn('id', $rows->filter(fn (AuditLog $r) => $r->action === 'pick_list.assigned')->map(fn (AuditLog $r) => $this->id($r->after['assigned_to'] ?? null))->all())->pluck('name', 'id')->map($string)->all();
        $events = [];
        foreach ($rows as $row) {
            $event = $this->event($row, $invoices, $orderReturns, $names);
            if ($event === null) {
                continue;
            }
            $actor = $row->actor;
            $hidden = $customer && $actor !== null && $actor->customer_id !== $viewer->customer_id;
            $events[] = [
                'id' => $row->id,
                'at' => $row->created_at->toIso8601ZuluString(),
                'actor_name' => $hidden ? null : $actor?->name,
                'actor_role' => $actor?->role->value,
                ...$event,
            ];
        }

        return $events;
    }

    /**
     * @param  array<int, string>  $invoices  id => number
     * @param  array<int, string>  $returns  id => number
     * @param  array<int, string>  $names  user id => name, for assignments
     * @return array{action: string, from: string|null, to: string|null, reason: string|null, reference: string|null}|null
     */
    private function event(AuditLog $row, array $invoices, array $returns, array $names): ?array
    {
        $before = $row->before ?? [];
        $after = $row->after ?? [];
        $text = fn (array $a, string $key): ?string => isset($a[$key]) && is_scalar($a[$key]) ? (string) $a[$key] : null;
        $event = fn (string $action, ?string $reason = null, ?string $reference = null, ?string $from = null, ?string $to = null): array => compact('action', 'from', 'to', 'reason', 'reference');
        $id = $row->subject_id ?? 0;

        return match (true) {
            $row->subject_type === 'order' && str_starts_with($row->action, 'order.') => match (true) {
                in_array($row->action, ['order.created', 'order.lines_replaced', 'order.warehouse_changed'], true) => $event($row->action),
                // Voiding an invoice sends the order back to shipped; unpacking, back to picking.
                ($after['by'] ?? null) === 'VoidInvoice' => $event('invoice.voided', $text($after, 'reason'), $text($after, 'invoice'), $text($before, 'status'), $text($after, 'status')),
                ($after['by'] ?? null) === 'UnpackOrder' => $event('order.unpacked', null, null, $text($before, 'status'), $text($after, 'status')),
                $row->action === 'order.submitted' => $event('order.submitted', null, null, $text($before, 'status'), $text($after, 'status')),
                default => $event($row->action, $text($after, 'reason'), $text($after, 'invoice'), $text($before, 'status'), $text($after, 'status')),
            },
            $row->subject_type === 'invoice' && in_array($row->action, ['invoice.paid', 'invoice.unpaid'], true) => $event($row->action, null, $invoices[$id] ?? null),
            $row->subject_type === 'pick_list' && $row->action === 'pick_list.claimed' => $event($row->action),
            $row->subject_type === 'pick_list' && $row->action === 'pick_list.assigned' => $event($row->action, null, $names[$this->id($after['assigned_to'] ?? null)] ?? null),
            $row->subject_type === 'order_return' && $row->action === 'return.recorded' => $event($row->action, $text($after, 'reason'), $returns[$id] ?? null),
            $row->subject_type === 'order_return' && $row->action === 'return.rejected' => $event($row->action, $text($after, 'reason'), $returns[$id] ?? null),
            $row->subject_type === 'order_return' && $row->action === 'return.approved' => $event($row->action, null, $returns[$id] ?? null),
            // invoice.created and invoice.voided repeat the order's own moves; picks are line by line.
            default => null,
        };
    }

    private function id(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }
}
