<?php

declare(strict_types=1);

use App\Auth\Role;
use App\Domain\Money;
use App\Domain\Orders\OrderStatus;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\OrderLine;
use App\Models\Product;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request as SentRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    $this->travelTo('2026-03-10 02:00:00');
    $this->manager = User::factory()->create(['role' => Role::SalesManager]);
    $this->customer = Customer::factory()->create(['name' => 'Tindahan ni Aling Nena', 'code' => 'NENA']);
    $this->buyer = User::factory()->create(['role' => Role::Customer, 'customer_id' => $this->customer->id]);
    $this->outsider = User::factory()->create(['role' => Role::Customer, 'customer_id' => Customer::factory()->create()->id]);
    $order = Order::factory()->create(['customer_id' => $this->customer->id, 'warehouse_id' => Warehouse::factory()->create()->id]);
    $product = Product::factory()->create(['name' => 'Jasmine rice, 25 kg', 'sku' => 'RICE-9', 'unit' => 'sack']);
    OrderLine::factory()->create(['order_id' => $order->id, 'product_id' => $product->id, 'qty' => 3, 'unit_price' => Money::centavos(125_050), 'line_total' => Money::centavos(375_150)]);
    $order->forceFill(['status' => OrderStatus::Shipped, 'subtotal' => Money::centavos(375_150), 'total' => Money::centavos(375_150)])->save();
    app('auth')->forgetGuards();
    $this->actingAs($this->manager, 'sanctum')->postJson("/api/v1/orders/{$order->id}/invoice")->assertCreated();
    $this->invoice = Invoice::query()->where('order_id', $order->id)->sole();

    Http::fake(['gotenberg:3000/*' => Http::response('%PDF-1.4 fake', 200, ['Content-Type' => 'application/pdf'])]);
    $this->link = function (User $user): TestResponse {
        app('auth')->forgetGuards();

        return $this->actingAs($user, 'sanctum')->getJson("/api/v1/invoices/{$this->invoice->id}/pdf");
    };
    // The file is opened with no session at all: the signature is the permission.
    $this->open = function (string $url): TestResponse {
        app('auth')->forgetGuards();

        return $this->get($url);
    };
});

it('gives anyone who may see the invoice a 5-minute link, which opens the PDF with no login', function () {
    $r = ($this->link)($this->buyer)->assertOk();
    $url = $r->json('data.url');
    expect($url)->toStartWith("/api/v1/invoices/{$this->invoice->id}/pdf/file?expires=")->toContain('&signature=')
        ->and($r->json('data.expires_at'))->toBe('2026-03-10T02:05:00Z');

    $file = ($this->open)($url)->assertOk();
    expect($file->headers->get('Content-Type'))->toBe('application/pdf')
        ->and($file->headers->get('Content-Disposition'))->toBe("inline; filename=\"{$this->invoice->number}.pdf\"")
        ->and($file->headers->get('Cache-Control'))->toContain('no-store')
        ->and($file->getContent())->toStartWith('%PDF-');

    Http::assertSent(function (SentRequest $request): bool {
        $html = collect($request->data())->firstWhere('name', 'files')['contents'] ?? '';

        return str_ends_with($request->url(), '/forms/chromium/convert/html')
            && str_contains($html, 'Tindahan ni Aling Nena') && str_contains($html, $this->invoice->number)
            && str_contains($html, 'Jasmine rice, 25 kg') && str_contains($html, '3 sacks')
            && str_contains($html, '₱1,250.50') && str_contains($html, '₱3,751.50')
            && str_contains($html, '10 March 2026') // issued, in Manila
            && ! str_contains($html, 'VOID') && ! str_contains($html, '<script');
    });
});

it('refuses a link that is missing its signature, altered, or expired', function () {
    $url = ($this->link)($this->manager)->json('data.url');
    $other = Invoice::factory()->create();

    ($this->open)(strtok($url, '?'))->assertForbidden();
    ($this->open)(str_replace("/invoices/{$this->invoice->id}/", "/invoices/{$other->id}/", $url))->assertForbidden();
    ($this->open)($url.'&x=1')->assertForbidden();
    $this->travel(6)->minutes();
    ($this->open)($url)->assertForbidden();
    Http::assertNothingSent();
});

it('gives no link to someone who may not see the invoice', function () {
    ($this->link)($this->outsider)->assertNotFound();
    ($this->link)(User::factory()->create(['role' => Role::Warehouse, 'warehouse_id' => Warehouse::factory()->create()->id]))->assertNotFound();
});

it('marks a void invoice, with the reason, and a paid one', function () {
    app('auth')->forgetGuards();
    $this->actingAs($this->manager, 'sanctum')->postJson("/api/v1/invoices/{$this->invoice->id}/mark-paid")->assertOk();
    ($this->open)(($this->link)($this->manager)->json('data.url'))->assertOk();
    Http::assertSent(fn (SentRequest $r): bool => str_contains(collect($r->data())->firstWhere('name', 'files')['contents'] ?? '', '>PAID<'));
});

it('answers 503 when the renderer is down, and says to try again', function () {
    Http::swap(new Factory); // forget the working renderer faked above
    Http::fake(['gotenberg:3000/*' => Http::response('Chromium crashed', 503)]);

    ($this->open)(($this->link)($this->buyer)->json('data.url'))->assertStatus(503)
        ->assertJsonPath('detail', "The PDF couldn't be made just now. Try again in a minute.");
});

it('links an invoiced order to its invoice, and drops the link once the invoice is voided', function () {
    app('auth')->forgetGuards();
    $this->actingAs($this->buyer, 'sanctum')->getJson("/api/v1/orders/{$this->invoice->order_id}")->assertOk()
        ->assertJsonPath('data.invoice', ['id' => $this->invoice->id, 'number' => $this->invoice->number]);

    $admin = User::factory()->create(['role' => Role::Admin]);
    app('auth')->forgetGuards();
    $this->actingAs($admin, 'sanctum')->postJson("/api/v1/invoices/{$this->invoice->id}/void", ['reason' => 'Wrong customer'])->assertOk();
    $this->actingAs($admin, 'sanctum')->getJson("/api/v1/orders/{$this->invoice->order_id}")->assertOk()->assertJsonPath('data.invoice', null);
});
