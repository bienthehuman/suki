<?php

declare(strict_types=1);

namespace Tests\Concurrency;

use App\Actions\Catalog\AddPriceListItem;
use App\Actions\Catalog\CreateProduct;
use App\Actions\Catalog\CreateWarehouse;
use App\Actions\Credit\CreditExposure;
use App\Actions\Credit\CustomerTransaction;
use App\Actions\Invoices\InvoiceOrder;
use App\Actions\Invoices\VoidInvoice;
use App\Actions\Orders\CreateDraftOrder;
use App\Actions\Orders\ReplaceDraftLines;
use App\Actions\Orders\SubmitOrder;
use App\Actions\Stock\AdjustStock;
use App\Actions\Stock\ReceiveStock;
use App\Actions\Stock\RecordCount;
use App\Actions\Stock\ReleaseStock;
use App\Actions\Stock\ReserveStock;
use App\Actions\Stock\ReverseMovement;
use App\Actions\Users\UpdateUser;
use App\Domain\Money;
use App\Domain\Orders\OrderStatus;
use App\Domain\Stock\InsufficientStock;
use App\Models\StockMovement;
use App\Models\User;
use App\Support\Stock\StockReconciler;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** What a worker can do. Each runs in its own process. */
final class Scenarios
{
    /** @param list<array{int, int}> $lines in the order given, which JSON objects would not guarantee */
    public static function receive(int $warehouse, array $lines, int $user, int $times = 1): void
    {
        for ($i = 0; $i < $times; $i++) {
            app(ReceiveStock::class)->handle($warehouse, array_column($lines, 1, 0), User::query()->findOrFail($user));
        }
    }

    public static function adjust(int $warehouse, int $product, int $qty, int $user): void
    {
        app(AdjustStock::class)->handle($warehouse, $product, $qty, 'race', User::query()->findOrFail($user));
    }

    public static function count(int $warehouse, int $product, int $counted, int $user): void
    {
        app(RecordCount::class)->handle($warehouse, [$product => $counted], User::query()->findOrFail($user));
    }

    public static function reverse(int $movement, int $user): void
    {
        app(ReverseMovement::class)->handle($movement, 'race', User::query()->findOrFail($user));
    }

    /** Reverses inside a transaction whose MySQL snapshot predates everyone's work. */
    public static function reverseWithOldSnapshot(int $movement, int $user): void
    {
        DB::transaction(function () use ($movement, $user): void {
            StockMovement::query()->count();
            usleep(400_000);
            self::reverse($movement, $user);
        }, attempts: 3); // MariaDB refuses a stale snapshot and asks for a retry
    }

    public static function product(int $i, int $user): void
    {
        app(CreateProduct::class)->handle(['sku' => "race-{$i}", 'barcode' => "race-{$i}", 'name' => 'x', 'unit' => 'pc', 'base_price' => Money::zero()], User::query()->findOrFail($user));
    }

    public static function tier(int $list, int $product, int $user): void
    {
        app(AddPriceListItem::class)->handle($list, $product, 5, Money::centavos(1), User::query()->findOrFail($user));
    }

    public static function warehouse(int $i, int $user): void
    {
        app(CreateWarehouse::class)->handle(['code' => "race-{$i}", 'name' => 'x'], User::query()->findOrFail($user));
    }

    public static function reconcile(int $times): void
    {
        for ($i = 0; $i < $times; $i++) {
            if (($drift = app(StockReconciler::class)->drift()) !== []) {
                throw new RuntimeException('false drift '.json_encode($drift));
            }
        }
    }

    /**
     * Reserves and makes the order that holds it, the bare bones of SubmitOrder.
     *
     * @param  list<array{int, int}>  $lines  in the order given
     */
    public static function order(string $number, int $warehouse, array $lines, int $customer, int $user, int $times = 1, int $attempts = 3): void
    {
        for ($i = 0; $i < $times; $i++) {
            DB::transaction(function () use ($number, $i, $warehouse, $lines, $customer, $user): void {
                app(ReserveStock::class)->handle($warehouse, array_column($lines, 1, 0));
                self::record("{$number}-{$i}", $warehouse, $lines, $customer, $user);
            }, $attempts);
        }
    }

    /** Orders inside a transaction whose MySQL snapshot predates everyone's work. */
    public static function orderWithOldSnapshot(string $number, int $warehouse, int $product, int $customer, int $user): void
    {
        $try = 0;
        DB::transaction(function () use ($number, $warehouse, $product, $customer, $user, &$try): void {
            StockMovement::query()->count();
            usleep($try++ === 0 ? 400_000 : 0);
            app(ReserveStock::class)->handle($warehouse, [$product => 1]);
            self::record($number, $warehouse, [[$product, 1]], $customer, $user);
        }, attempts: 3);
    }

    /**
     * @param  'overwrite'|'increment'  $how
     * @param  'before'|'inside'  $check  whether stock is checked before the transaction or inside it
     */
    public static function naiveOrder(string $how, string $check, string $number, int $warehouse, int $product, int $customer, int $user): void
    {
        $naive = new NaiveReserveStock;
        $read = $check === 'before' ? $naive->decide($warehouse, $product, 1) : null;

        DB::transaction(function () use ($naive, $how, $read, $number, $warehouse, $product, $customer, $user): void {
            $naive->{$how}($warehouse, $product, 1, $read ?? $naive->decide($warehouse, $product, 1));
            self::record($number, $warehouse, [[$product, 1]], $customer, $user);
        }, attempts: 3);
    }

    /**
     * Orders and cancels, over and over. Running out is fine here; a deadlock isn't.
     *
     * @param  list<array{int, int}>  $lines  in the order given
     */
    public static function orderAndCancel(string $number, int $warehouse, array $lines, int $customer, int $user, int $times): void
    {
        for ($i = 0; $i < $times; $i++) {
            try {
                self::order("{$number}-{$i}", $warehouse, $lines, $customer, $user, attempts: 1);
            } catch (InsufficientStock) {
                continue;
            }
            DB::transaction(function () use ($number, $i, $warehouse, $lines): void {
                app(ReleaseStock::class)->handle($warehouse, array_column($lines, 1, 0));
                DB::table('orders')->where('number', "{$number}-{$i}-0")->update(['status' => OrderStatus::Cancelled]);
            }, attempts: 1);
        }
    }

    public static function submit(int $order, int $version, int $user): void
    {
        app(SubmitOrder::class)->handle($order, $version, User::query()->findOrFail($user));
    }

    public static function draft(int $customer, int $product, int $user, int $times = 1): void
    {
        for ($i = 0; $i < $times; $i++) {
            app(CreateDraftOrder::class)->handle($customer, [$product => 1], User::query()->findOrFail($user));
        }
    }

    public static function replaceLines(int $order, int $version, int $product, int $qty, int $user): void
    {
        app(ReplaceDraftLines::class)->handle($order, $version, [$product => $qty], User::query()->findOrFail($user));
    }

    /** The whole way in: a real request through routing, auth and the error handler. */
    public static function submitOverHttp(int $order, int $version, string $token): string
    {
        $request = Request::create("/api/v1/orders/{$order}/submit", 'POST', server: ['HTTP_AUTHORIZATION' => "Bearer {$token}", 'HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json'], content: (string) json_encode(['version' => $version]));
        $response = app(Kernel::class)->handle($request);
        $body = json_decode((string) $response->getContent(), true);

        return $response->getStatusCode().' '.($body['data']['status'] ?? basename($body['type'] ?? ''));
    }

    /** Ships over HTTP with an Idempotency-Key: "status first|replayed" and a hash of the body as data. */
    public static function shipOverHttp(int $order, string $token, string $key): string
    {
        $request = Request::create("/api/v1/orders/{$order}/ship", 'POST', server: ['HTTP_AUTHORIZATION' => "Bearer {$token}", 'HTTP_ACCEPT' => 'application/json', 'HTTP_IDEMPOTENCY_KEY' => $key]);
        $response = app(Kernel::class)->handle($request);
        $body = json_decode((string) $response->getContent(), true);
        $sorted = function (mixed $v) use (&$sorted): mixed {
            if (is_array($v) && ! array_is_list($v)) {
                ksort($v);
            }

            return is_array($v) ? array_map($sorted, $v) : $v;
        };

        return $response->getStatusCode().' '.($response->headers->get('Idempotent-Replayed') === 'true' ? 'replayed' : 'first').' '.md5((string) json_encode($sorted($body)));
    }

    /** Runs any order, pick list or transfer action by name, as a user: action(id, ...more, user). */
    public static function act(string $action, int $id, int $user, mixed ...$more): void
    {
        app("App\\Actions\\{$action}")->handle($id, ...[...$more, User::query()->findOrFail($user)]);
    }

    /** One admin deactivates another: what a lockout race looks like. */
    public static function deactivate(int $user, int $actor): void
    {
        $target = User::query()->findOrFail($user);
        app(UpdateUser::class)->handle($user, ['name' => $target->name, 'email' => $target->email, 'role' => $target->role, 'warehouse_id' => null, 'is_active' => false, 'password' => null], User::query()->findOrFail($actor));
    }

    public static function invoiceAndVoid(int $order, int $user, int $times): void
    {
        for ($i = 0; $i < $times; $i++) {
            $actor = User::query()->findOrFail($user);
            app(VoidInvoice::class)->handle(app(InvoiceOrder::class)->handle($order, $actor)->id, 'race', $actor);
        }
    }

    public static function watchExposure(int $customer, int $expected, int $times): void
    {
        for ($i = 0; $i < $times; $i++) {
            $seen = app(CustomerTransaction::class)->run($customer, fn (): int => app(CreditExposure::class)->handle($customer)->centavos);
            if ($seen !== $expected) {
                throw new RuntimeException("saw {$seen}");
            }
        }
    }

    /** @param list<array{int, int}> $lines */
    private static function record(string $number, int $warehouse, array $lines, int $customer, int $user): void
    {
        $order = DB::table('orders')->insertGetId(['number' => $number, 'customer_id' => $customer, 'warehouse_id' => $warehouse, 'status' => OrderStatus::Approved, 'placed_by' => $user]);
        DB::table('order_lines')->insert(array_map(fn (array $line): array => ['order_id' => $order, 'product_id' => $line[0], 'qty' => $line[1]], $lines));
    }
}
