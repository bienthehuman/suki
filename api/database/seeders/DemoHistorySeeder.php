<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Actions\Invoices\InvoiceOrder;
use App\Actions\Invoices\MarkInvoicePaid;
use App\Actions\Invoices\VoidInvoice;
use App\Actions\Orders\ApproveOrder;
use App\Actions\Orders\CancelOrder;
use App\Actions\Orders\CreateDraftOrder;
use App\Actions\Orders\PackOrder;
use App\Actions\Orders\RejectOrder;
use App\Actions\Orders\ShipOrder;
use App\Actions\Orders\SubmitOrder;
use App\Actions\PickLists\AssignPickList;
use App\Actions\PickLists\RecordPick;
use App\Actions\Stock\ReceiveStock;
use App\Auth\Role;
use App\Domain\Orders\OrderStatus;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\PickList;
use App\Models\Product;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Six months of orders, made by the real actions with the clock set back, so they
 * obey every rule. Everything happens in date order: a credit decision sees the
 * debts of that day, and invoice numbers follow the calendar.
 *
 * The first run stores the moment it is told from. A rerun replays the same events
 * and does only those whose order is still waiting for them, so an interrupted seed
 * finishes; once finished it does nothing.
 */
class DemoHistorySeeder extends Seeder
{
    use DemoOnly;

    /** Tests make fewer. */
    public static int $orders = 240;

    public const int DAYS = 182;

    private const string ROW = 'demo_history';

    /** @var array<string, User> */
    private array $users = [];

    /** @var list<int> */
    private array $customers = [];

    /** @var list<int> */
    private array $products = [];

    /** @var array<int, int> plan index => order id */
    private array $made = [];

    public function run(): void
    {
        $this->demoPassword();
        $row = fn (string $period) => DB::table('number_sequences')->where('name', self::ROW)->where('period', $period);

        if ($row('done')->exists()) {
            return;
        }
        if (! $row('anchor')->exists()) {
            DB::table('number_sequences')->insert(['name' => self::ROW, 'period' => 'anchor', 'next_value' => now()->timestamp]);
        }
        $anchor = $row('anchor')->value('next_value');
        $end = CarbonImmutable::createFromTimestamp(is_numeric($anchor) ? (int) $anchor : 0, 'UTC');

        foreach (User::query()->where('email', 'like', '%@suki.test')->get() as $user) {
            $this->users[strstr($user->email, '@', true) ?: ''] = $user;
        }
        $demo = [...array_map(fn (int $n): string => sprintf('C%03d', $n), range(1, count(DemoCustomerSeeder::NAMES))), 'DEMO'];
        $this->customers = array_values(Customer::query()->whereIn('code', $demo)->where('is_active', true)->orderBy('id')->get()->map(fn (Customer $c): int => $c->id)->values()->all());
        $skus = array_map(fn (array $p): string => $p[0]['sku'], array_filter(DemoCatalogSeeder::products(), fn (array $p): bool => $p[1] > 0));
        $this->products = array_values(Product::query()->whereIn('sku', $skus)->where('is_active', true)->orderBy('id')->get()->map(fn (Product $p): int => $p->id)->values()->all());

        $clock = Carbon::getTestNow();

        try {
            foreach ($this->events($end) as [$at, , $i, $step]) {
                Carbon::setTestNow($at);
                $this->step($i, $step, $at);
            }
        } finally {
            Carbon::setTestNow($clock);
        }

        DB::table('number_sequences')->insert(['name' => self::ROW, 'period' => 'done', 'next_value' => 1]);
    }

    /** @return list<array{CarbonImmutable, int, int, string}> when, tie-breaker, order, step; in date order */
    private function events(CarbonImmutable $end): array
    {
        $events = [];
        $n = 0;

        for ($i = 0; $i < self::$orders; $i++) {
            $left = self::$orders - 1 - $i;
            // Orders become a little more frequent, and each starts at its own second.
            $start = $end->subMinutes(intdiv($left * $left * (self::DAYS * 1440 - 600), (self::$orders - 1) ** 2) + 600 + $left)->addSeconds($i % 60);
            $steps = ['create' => 0, 'submit' => 20, 'decide' => 180, 'cancel' => 240, 'pick' => 300, 'pack' => 360, 'ship' => 480, 'invoice' => 540];
            $stop = $left < 24 ? ['create', 'submit', 'decide', 'pick', 'pack', 'ship'][$left % 6] : 'invoice'; // the latest are still on their way

            foreach ($steps as $step => $minutes) {
                if ($step !== 'cancel' || $i % 17 === 5) {
                    $events[] = [$start->addMinutes($minutes), $n++, $i, $step];
                }
                if ($step === $stop) {
                    break;
                }
            }

            if ($stop === 'invoice' && $i % 60 === 50) {
                $events[] = [$start->addMinutes(600), $n++, $i, 'void'];
                $events[] = [$start->addMinutes(660), $n++, $i, 'invoice'];
            }
            if ($stop === 'invoice' && $i % 11 !== 0) { // the rest never paid
                $events[] = [$start->addMinutes(720)->addDays(5 + ($i * 7) % 40), $n++, $i, 'pay'];
            }
        }

        $events = array_values(array_filter($events, fn (array $e): bool => $e[0] <= $end));
        usort($events, fn (array $a, array $b): int => [$a[0]->timestamp, $a[1]] <=> [$b[0]->timestamp, $b[1]]);

        return $events;
    }

    private function step(int $i, string $step, CarbonImmutable $at): void
    {
        $customer = $this->customers[($i * 7) % count($this->customers)];

        if ($step === 'create') {
            // After an interruption, the order this event made before is known by its customer and second.
            $made = Order::query()->where('customer_id', $customer)->where('created_at', $at->toDateTimeString())->value('id');
            $this->made[$i] = is_numeric($made) ? (int) $made : app(CreateDraftOrder::class)->handle($customer, $this->lines($i), $this->rep($customer))->id;

            return;
        }

        $order = Order::query()->findOrFail($this->made[$i]);
        $is = fn (OrderStatus ...$statuses): bool => in_array($order->status, $statuses, true);

        match (true) {
            $step === 'submit' && $is(OrderStatus::Draft) => $this->submit($order, $i, $customer),
            $step === 'decide' && $is(OrderStatus::PendingApproval) => $i % 3 === 0
                ? app(RejectOrder::class)->handle($order->id, 'Over the credit limit', $this->users['sales_manager'])
                : app(ApproveOrder::class)->handle($order->id, $this->users['sales_manager']),
            $step === 'cancel' && $is(OrderStatus::Approved, OrderStatus::PendingApproval) => app(CancelOrder::class)->handle($order->id, 'Ordered by mistake', $this->rep($customer)),
            $step === 'pick' && $is(OrderStatus::Approved, OrderStatus::Picking) => $this->pick($order),
            $step === 'pack' && $is(OrderStatus::Picking) => app(PackOrder::class)->handle($order->id, $this->picker($order)),
            $step === 'ship' && $is(OrderStatus::Packed) => app(ShipOrder::class)->handle($order->id, $this->picker($order)),
            $step === 'invoice' && $is(OrderStatus::Shipped) => app(InvoiceOrder::class)->handle($order->id, $this->users['sales_manager']),
            $step === 'void' && $is(OrderStatus::Invoiced) => $this->void($order),
            $step === 'pay' && $is(OrderStatus::Invoiced) => $this->pay($order),
            default => null,
        };
    }

    /** Receives what the order needs first, so the history leaves the shelves as the catalog seeder filled them. */
    private function submit(Order $order, int $i, int $customer): void
    {
        app(ReceiveStock::class)->handle($order->warehouse_id, $this->lines($i), $this->picker($order));
        app(SubmitOrder::class)->handle($order->id, $order->version, $this->rep($customer));
    }

    private function pick(Order $order): void
    {
        $list = PickList::query()->where('order_id', $order->id)->sole();
        $picker = $this->picker($order);

        if ($list->assigned_to === null) {
            app(AssignPickList::class)->handle($list->id, $picker->id, $this->users['sales_manager']);
        }

        foreach ($list->lines()->with('orderLine.product')->orderBy('id')->get() as $line) {
            if ($line->qty_picked < $line->qty_to_pick) {
                app(RecordPick::class)->handle($list->id, $line->id, $line->orderLine->product->barcode, $line->qty_to_pick - $line->qty_picked, $picker);
            }
        }
    }

    private function void(Order $order): void
    {
        // Once only: after an interruption the second invoice must not be voided too.
        if (! Invoice::query()->where('order_id', $order->id)->whereNotNull('voided_at')->exists()) {
            app(VoidInvoice::class)->handle($this->invoice($order)->id, 'Wrong delivery address', $this->users['admin']);
        }
    }

    private function pay(Order $order): void
    {
        $invoice = $this->invoice($order);

        if ($invoice->paid_at === null) {
            app(MarkInvoicePaid::class)->handle($invoice->id, $this->users['sales_manager']);
        }
    }

    private function invoice(Order $order): Invoice
    {
        return Invoice::query()->where('order_id', $order->id)->whereNull('voided_at')->sole();
    }

    /** The demo picker of the order's warehouse. */
    private function picker(Order $order): User
    {
        foreach ($this->users as $user) {
            if ($user->role === Role::Warehouse && $user->warehouse_id === $order->warehouse_id) {
                return $user;
            }
        }

        throw new RuntimeException("No demo picker for warehouse {$order->warehouse_id}.");
    }

    private function rep(int $customer): User
    {
        $rep = Customer::query()->findOrFail($customer)->sales_rep_id;

        return User::query()->findOrFail($rep);
    }

    /** @return array<int, int> productId => qty */
    private function lines(int $i): array
    {
        $lines = [];
        for ($l = 0; $l < 2 + $i % 5; $l++) {
            $lines[$this->products[($i * 31 + $l * 47) % count($this->products)]] = 1 + ($i * 3 + $l * 5) % 9;
        }

        return $lines;
    }
}
