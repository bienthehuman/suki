<?php

declare(strict_types=1);

use App\Actions\Catalog\CreateProduct;
use App\Actions\Catalog\CreateWarehouse;
use App\Actions\Imports\ImportProducts;
use App\Auth\Role;
use App\Domain\Money;
use App\Jobs\RunProductImport;
use App\Models\ImportRun;
use App\Models\Product;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    Storage::fake('local');
    $this->admin = User::factory()->create(['role' => Role::Admin, 'name' => 'Ada Admin']);
    app(CreateWarehouse::class)->handle(['code' => 'w1', 'name' => 'One'], $this->admin);
    $this->as = function (User $user, string $method, string $uri, array $data = []): TestResponse {
        app('auth')->forgetGuards();

        return $this->actingAs($user, 'sanctum')->json($method, "/api/v1/{$uri}", $data);
    };
    /** Uploads this CSV text as the admin; the sync queue runs the import before it answers. */
    $this->import = fn (string $csv, string $name = 'products.csv'): TestResponse => ($this->as)($this->admin, 'POST', 'imports/products', ['file' => UploadedFile::fake()->createWithContent($name, $csv)]);
    $this->report = function (int $id): array {
        $response = ($this->as)($this->admin, 'GET', "imports/{$id}/errors")->assertOk();
        $lines = array_map(str_getcsv(...), array_filter(explode("\n", $response->streamedContent())));

        return $lines;
    };
});

it('T11: imports 5,000 products with 20 bad rows: 4,980 imported, and a report lists the 20', function () {
    $bad = array_map(fn (int $n) => $n * 250, range(1, 20)); // rows 250, 500, ... 5000
    $rows = ['sku,barcode,name,unit,base_price,reorder_point'];
    foreach (range(1, 5000) as $n) {
        $rows[] = in_array($n, $bad, true)
            ? sprintf('T-%05d,BC-%05d,Bad %d,case,free,10', $n, $n, $n) // not pesos
            : sprintf('T-%05d,BC-%05d,Product %d,case,%d.50,10', $n, $n, $n, $n);
    }

    $id = ($this->import)(implode("\n", $rows)."\n")->assertStatus(202)->json('data.id');

    $run = ($this->as)($this->admin, 'GET', "imports/{$id}")->assertOk()->json('data');
    expect($run)->toMatchArray(['status' => 'completed', 'total_rows' => 5000, 'imported_rows' => 4980, 'failed_rows' => 20, 'has_error_report' => true, 'file_name' => 'products.csv', 'created_by_name' => 'Ada Admin'])
        ->and(Product::query()->where('sku', 'like', 'T-%')->count())->toBe(4980)
        ->and(Product::query()->where('sku', 'T-00007')->sole()->base_price->equals(Money::centavos(750)))->toBeTrue()
        ->and(DB::table('stock_levels')->join('products', 'products.id', '=', 'stock_levels.product_id')->where('sku', 'like', 'T-%')->count())->toBe(4980)
        ->and(DB::table('audit_logs')->where('action', 'product.created')->count())->toBe(4980);

    $report = ($this->report)($id);
    expect($report[0])->toBe(['line', 'error', 'sku', 'barcode', 'name', 'unit', 'base_price', 'reorder_point'])
        ->and(array_column(array_slice($report, 1), 0))->toBe(array_map(fn (int $n) => (string) ($n + 1), $bad)) // the file's line, after the header
        ->and($report[1])->toBe(['251', 'The base price must be in pesos, like 283.20.', 'T-00250', 'BC-00250', 'Bad 250', 'case', 'free', '10']);
});

it('updates products by SKU, keeps whether they are for sale, and reads the header in any order', function () {
    $old = app(CreateProduct::class)->handle([...Product::factory()->raw(), 'sku' => 'KEEP-1', 'barcode' => 'K1', 'base_price' => Money::centavos(100)], $this->admin);
    Product::query()->whereKey($old->id)->update(['is_active' => false]);

    // A BOM, other columns, another order, a quoted comma, blank lines, and lower-case codes.
    $csv = "\u{FEFF}Name,SKU,notes,Barcode,Unit,Base_Price,Reorder_Point\n\"Rice, 25 kg\",keep-1,x,k1,sack,1500,5\n\nNew one,new-1,y,n1,pc,0.5,0\n";
    $id = ($this->import)($csv)->json('data.id');

    $kept = Product::query()->whereKey($old->id)->sole();
    expect(ImportRun::query()->findOrFail($id))->status->value->toBe('completed')->imported_rows->toBe(2)->failed_rows->toBe(0)->error_report_path->toBeNull()
        ->and([$kept->name, $kept->unit, $kept->base_price->equals(Money::centavos(150_000)), $kept->reorder_point, $kept->is_active])->toBe(['Rice, 25 kg', 'sack', true, 5, false])
        ->and(Product::query()->where('sku', 'NEW-1')->sole())->barcode->toBe('N1')->is_active->toBeTrue()
        ->and(Product::query()->where('sku', 'NEW-1')->sole()->base_price->equals(Money::centavos(50)))->toBeTrue();
    ($this->as)($this->admin, 'GET', "imports/{$id}/errors")->assertNotFound();
});

it('lists a taken barcode, a short row and a formula, keeping the report safe to open', function () {
    app(CreateProduct::class)->handle([...Product::factory()->raw(), 'sku' => 'OTHER', 'barcode' => 'TAKEN'], $this->admin);
    $csv = "sku,barcode,name,unit,base_price,reorder_point\nA-1,TAKEN,Clash,pc,1,0\nA-2,B2\n=HYPERLINK(\"http://x\"),,@SUM(1),pc,1,0\nA-3,B3,Fine,pc,1,0\n";

    $id = ($this->import)($csv)->json('data.id');

    expect(ImportRun::query()->findOrFail($id))->imported_rows->toBe(1)->failed_rows->toBe(3);
    $report = ($this->report)($id);
    expect($report[1])->toBe(['2', 'Another product has this SKU or barcode.', 'A-1', 'TAKEN', 'Clash', 'pc', '1', '0'])
        ->and($report[2])->toBe(['3', 'This row has fewer columns than the header.', 'A-2', 'B2'])
        ->and($report[3][0])->toBe('4')
        ->and(array_slice($report[3], 2, 3))->toBe(["'=HYPERLINK(\"http://x\")", '', "'@SUM(1)"]);
});

it('fails the whole run, importing nothing, when the file is not a product CSV', function (string $csv, string $error) {
    $id = ($this->import)($csv)->assertStatus(202)->json('data.id');

    expect(($this->as)($this->admin, 'GET', "imports/{$id}")->json('data'))->toMatchArray(['status' => 'failed', 'error' => $error, 'imported_rows' => 0])
        ->and(Product::query()->count())->toBe(0);
})->with([
    'missing columns' => ["sku,name\nA,B\n", 'The first row must name the columns. Missing: barcode, unit, base_price, reorder_point.'],
    'empty' => ["\n\n", 'The file is empty.'],
    'not UTF-8' => ["sku,barcode,name,unit,base_price,reorder_point\xFF\n", 'The file must be UTF-8 text. Save it from your spreadsheet as "CSV UTF-8".'],
]);

it('refuses too many rows', function () {
    $csv = "sku,barcode,name,unit,base_price,reorder_point\n".str_repeat("A,B,C,pc,1,0\n", ImportProducts::MAX_ROWS + 1);
    $id = ($this->import)($csv)->json('data.id');

    expect(ImportRun::query()->findOrFail($id))->status->value->toBe('failed')->error->toContain('more than 10,000 rows');
});

it('marks a run failed when the worker gives up on it', function () {
    $run = ImportRun::query()->create(['type' => 'products', 'file_path' => 'imports/x.csv', 'status' => 'running', 'created_by' => $this->admin->id]);

    (new RunProductImport($run->id))->failed(new RuntimeException('boom'));

    expect($run->refresh())->status->value->toBe('failed')->error->toContain('import the file again')->finished_at->not->toBeNull();
});

it('is for admins only, and lists runs newest first', function () {
    $first = ($this->import)("sku,barcode,name,unit,base_price,reorder_point\n")->json('data.id');
    $second = ($this->import)("sku,barcode,name,unit,base_price,reorder_point\nA,B,C,pc,1,0\n")->json('data.id');
    expect(array_column(($this->as)($this->admin, 'GET', 'imports')->assertOk()->json('data'), 'id'))->toBe([$second, $first]);

    foreach ([Role::SalesManager, Role::SalesRep, Role::Warehouse] as $role) {
        $user = User::factory()->create(['role' => $role, 'warehouse_id' => $role === Role::Warehouse ? DB::table('warehouses')->value('id') : null]);
        ($this->as)($user, 'POST', 'imports/products', ['file' => UploadedFile::fake()->createWithContent('p.csv', 'sku')])->assertForbidden();
        foreach (['imports', "imports/{$second}", "imports/{$second}/errors"] as $uri) {
            ($this->as)($user, 'GET', $uri)->assertForbidden();
        }
    }
    ($this->as)($this->admin, 'POST', 'imports/products', [])->assertUnprocessable();
    ($this->as)($this->admin, 'POST', 'imports/products', ['file' => UploadedFile::fake()->createWithContent('photo.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8DwHwAFBQIAX8jx0gAAAABJRU5ErkJggg=='))])->assertUnprocessable();
    expect(ImportRun::query()->count())->toBe(2);
});
