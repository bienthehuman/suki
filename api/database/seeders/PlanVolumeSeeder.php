<?php

declare(strict_types=1);

namespace Database\Seeders;

use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Three years of invoices for 2,000 customers: enough rows that the execution plans saved by
 * `report:ar-aging --plan` show what the optimizer does at scale (`make plans`). The demo seed
 * has about 200 invoices, where any plan is a full scan.
 *
 * Not part of DatabaseSeeder: run after it, in a database of its own. Deterministic, and adds
 * nothing if it has run before. Most old invoices are paid and a few are void, so about one
 * invoice in thirteen is still open.
 */
final class PlanVolumeSeeder extends Seeder
{
    public const int CUSTOMERS = 2_000;

    public const int INVOICES = 60_000;

    /** Rows built in memory at a time. */
    private const int BATCH = 3_000;

    /** SQL Server takes at most 2,100 parameters a statement. */
    private const int CHUNK = 150;

    public function run(): void
    {
        if (! app()->environment('local')) {
            throw new RuntimeException('The plan volume is only seeded when APP_ENV is local.');
        }
        if (DB::table('customers')->where('code', 'PLAN-00001')->exists()) {
            return;
        }

        $warehouse = DB::table('warehouses')->orderBy('id')->value('id');
        $user = DB::table('users')->where('role', 'admin')->orderBy('id')->value('id');
        if (! is_numeric($warehouse) || ! is_numeric($user)) {
            throw new RuntimeException('Seed the demo data first: the volume needs a warehouse and an admin.');
        }

        DB::transaction(fn () => $this->seed((int) $warehouse, (int) $user));
    }

    private function seed(int $warehouse, int $user): void
    {
        mt_srand(2026);
        $at = fn (CarbonImmutable $t): string => $t->format('Y-m-d H:i:s');
        $now = CarbonImmutable::now('UTC')->startOfMinute();

        $customers = [];
        for ($c = 1; $c <= self::CUSTOMERS; $c++) {
            $code = sprintf('PLAN-%05d', $c);
            $customers[] = ['code' => $code, 'name' => "Volume customer {$code}", 'credit_limit' => 0, 'payment_terms_days' => 30, 'created_at' => $at($now), 'updated_at' => $at($now)];
        }
        foreach (array_chunk($customers, self::CHUNK) as $chunk) {
            DB::table('customers')->insert($chunk);
        }
        $customerIds = DB::table('customers')->where('code', 'like', 'PLAN-%')->orderBy('id')->pluck('id')->all();

        for ($batch = 0; $batch < self::INVOICES; $batch += self::BATCH) {
            $orders = [];
            $invoices = [];
            for ($i = $batch + 1; $i <= $batch + self::BATCH; $i++) {
                $issued = $now->subMinutes(mt_rand(0, 3 * 365 * 24 * 60));
                $due = $issued->addDays(30);
                $amount = mt_rand(10, 5_000) * 100;
                $number = sprintf('%06d', $i);
                $orders[] = [
                    'number' => "PLAN-O-{$number}", 'customer_id' => $customerIds[mt_rand(0, count($customerIds) - 1)],
                    'warehouse_id' => $warehouse, 'status' => 'invoiced', 'subtotal' => $amount, 'total' => $amount,
                    'placed_by' => $user, 'submitted_at' => $at($issued->subDays(2)), 'shipped_at' => $at($issued), 'created_at' => $at($issued), 'updated_at' => $at($issued),
                ];

                // Open: almost none past 120 days late, about half of the recent ones.
                $daysLate = (int) $due->diffInDays($now, false);
                $roll = mt_rand(1, 100);
                $state = match (true) {
                    $roll <= 2 => 'void',
                    $daysLate > 120 => $roll <= 4 ? 'open' : 'paid',
                    $daysLate > 0 => $roll <= 40 ? 'open' : 'paid',
                    default => $roll <= 70 ? 'open' : 'paid',
                };
                $invoices["PLAN-O-{$number}"] = [
                    'number' => "PLAN-I-{$number}", 'amount' => $amount, 'issued_at' => $at($issued), 'due_date' => $due->toDateString(),
                    'paid_at' => $state === 'paid' ? $at(min($issued->addDays(mt_rand(5, 60)), $now)) : null,
                    'paid_recorded_by' => $state === 'paid' ? $user : null,
                    'voided_at' => $state === 'void' ? $at(min($issued->addDay(), $now)) : null,
                    'void_reason' => $state === 'void' ? 'Volume data' : null,
                ];
            }
            foreach (array_chunk($orders, self::CHUNK) as $chunk) {
                DB::table('orders')->insert($chunk);
            }

            $orderIds = DB::table('orders')->whereBetween('number', [array_key_first($invoices), array_key_last($invoices)])->pluck('id', 'number')->all();
            $rows = [];
            foreach ($invoices as $order => $invoice) {
                $rows[] = ['order_id' => $orderIds[$order], ...$invoice];
            }
            foreach (array_chunk($rows, self::CHUNK) as $chunk) {
                DB::table('invoices')->insert($chunk);
            }
        }
    }
}
