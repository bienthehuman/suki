<?php

declare(strict_types=1);

use App\Domain\Money;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Order;
use App\Reports\ExecutionPlans;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;

it('prints receivables aging and sales from the command line', function () {
    $customer = Customer::factory()->create(['name' => 'Console Co']);
    Invoice::factory()->create([
        'order_id' => Order::factory()->create(['customer_id' => $customer->id])->id,
        'amount' => Money::centavos(123_456), 'issued_at' => now()->subDays(40), 'due_date' => now()->subDays(10)->toDateString(),
    ]);

    foreach (['report:ar-aging', 'report:sales-by-customer'] as $command) {
        expect(Artisan::call($command))->toBe(0);
        expect(Artisan::output())->toMatch('/Console Co\s.*₱1,234\.56/u');
    }
});

// The plans run on the owner connection, outside the test's transaction: no rows here, so
// nothing the test holds can block them (SQL Server would wait on uncommitted rows).
it('saves each report query\'s execution plan for this database', function () {
    $root = sys_get_temp_dir().'/suki-plans-'.getmypid();
    File::deleteDirectory($root);
    app()->instance(ExecutionPlans::class, new ExecutionPlans($root));

    $this->artisan('report:ar-aging --plan')->expectsOutputToContain('ar_aging')->assertSuccessful();
    $this->artisan('report:sales-by-customer --plan')->expectsOutputToContain('sales_by_customer_month')->assertSuccessful();

    $connection = config()->string('database.default');
    $files = array_map(fn (string $f) => basename($f), File::files("{$root}/{$connection}"));
    sort($files);
    $extension = ['mysql' => 'txt', 'mariadb' => 'json', 'pgsql' => 'txt', 'sqlsrv' => 'xml'][$connection];
    expect($files)->toBe(["ar_aging.{$extension}", "sales_by_customer_month.{$extension}"]);
    foreach (File::files("{$root}/{$connection}") as $file) {
        expect(trim($file->getContents()))->not->toBe('');
    }
    File::deleteDirectory($root);
});

it('commits a plan of each report for each database, using the indexes they rely on', function () {
    $dir = base_path(ExecutionPlans::DIR);
    foreach (['mysql' => 'txt', 'mariadb' => 'json', 'pgsql' => 'txt', 'sqlsrv' => 'xml'] as $db => $ext) {
        $aging = File::get("{$dir}/{$db}/ar_aging.{$ext}");
        $sales = File::get("{$dir}/{$db}/sales_by_customer_month.{$ext}");
        expect($sales)->toContain('invoices_voided_at_issued_at_order_id_amount_index');
        if ($db !== 'sqlsrv') { // SQL Server scans: see docs/DB_PORTABILITY.md
            expect($aging)->toContain('invoices_paid_at_voided_at_due_date_index');
        }
    }
});
