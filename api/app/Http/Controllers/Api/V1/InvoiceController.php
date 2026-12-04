<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Invoices\InvoiceAccess;
use App\Actions\Invoices\InvoiceOrder;
use App\Actions\Invoices\MarkInvoicePaid;
use App\Actions\Invoices\RenderInvoicePdf;
use App\Actions\Invoices\UnmarkInvoicePaid;
use App\Actions\Invoices\VoidInvoice;
use App\Domain\Invoices\AlreadyInvoiced;
use App\Domain\Invoices\InvoiceStatus;
use App\Domain\Orders\InvalidTransition;
use App\Http\Controllers\Controller;
use App\Http\Pagination\CursorPage;
use App\Http\Requests\Invoices\ListInvoicesRequest;
use App\Http\Requests\Orders\ReasonRequest;
use App\Http\Resources\InvoiceResource;
use App\Models\Invoice;
use App\Support\Pdf\PdfUnavailable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;

final class InvoiceController extends Controller
{
    /**
     * Invoices, oldest first.
     *
     * @response array{data: list<InvoiceResource>, meta: array{next_cursor: string|null, prev_cursor: string|null, limit: int}}
     *
     * @throws AuthorizationException
     */
    public function index(ListInvoicesRequest $request, InvoiceAccess $access): JsonResponse
    {
        Gate::authorize('viewAny', Invoice::class);

        $invoices = $access->visible($this->actor($request))->with('order.customer');
        $today = now(Invoice::TIMEZONE)->toDateString();

        match ($request->enum('status', InvoiceStatus::class)) {
            InvoiceStatus::Void => $invoices->whereNotNull('voided_at'),
            InvoiceStatus::Paid => $invoices->whereNotNull('paid_at'),
            InvoiceStatus::Open => $invoices->whereNull('voided_at')->whereNull('paid_at')->where('due_date', '>=', $today),
            InvoiceStatus::Overdue => $invoices->whereNull('voided_at')->whereNull('paid_at')->where('due_date', '<', $today),
            null => null,
        };

        if ($request->has('customer_id')) {
            $invoices->whereRelation('order', 'customer_id', $request->integer('customer_id'));
        }

        return CursorPage::respond($request, $invoices, InvoiceResource::class);
    }

    /**
     * One invoice.
     *
     * @throws AuthorizationException
     * @throws ModelNotFoundException
     */
    public function show(Request $request, int $invoice, InvoiceAccess $access): InvoiceResource
    {
        return new InvoiceResource($access->find($this->actor($request), $invoice, 'view'));
    }

    /**
     * A link to the invoice as a PDF, valid for 5 minutes.
     *
     * The link needs no login, so it opens in a new tab, a download or another app. It is relative to this host.
     *
     * @response array{data: array{url: string, expires_at: string}}
     *
     * @throws AuthorizationException
     * @throws ModelNotFoundException
     */
    public function pdfLink(Request $request, int $invoice, InvoiceAccess $access): JsonResponse
    {
        $found = $access->find($this->actor($request), $invoice, 'view');
        $expires = now()->addMinutes(5);

        return response()->json(['data' => [
            'url' => URL::temporarySignedRoute('v1.invoices.pdf.file', $expires, ['invoice' => $found->id], absolute: false),
            'expires_at' => $expires->toIso8601ZuluString(),
        ]]);
    }

    /**
     * The invoice as a PDF, through a signed link from `GET /invoices/{id}/pdf`.
     *
     * A missing, altered or expired signature is a 403.
     *
     * @throws PdfUnavailable
     */
    public function pdfFile(int $invoice, RenderInvoicePdf $render): Response
    {
        $found = Invoice::query()->findOrFail($invoice);

        return response($render->handle($found), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$found->number.'.pdf"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Invoice a shipped order.
     *
     * @throws AuthorizationException
     * @throws ModelNotFoundException
     * @throws AlreadyInvoiced
     * @throws InvalidTransition
     */
    public function store(Request $request, int $order, InvoiceOrder $create): JsonResponse
    {
        return (new InvoiceResource($create->handle($order, $this->actor($request))))->response()->setStatusCode(201);
    }

    /**
     * Record that an invoice was paid.
     *
     * @throws AuthorizationException
     * @throws ModelNotFoundException
     * @throws InvalidTransition
     */
    public function markPaid(Request $request, int $invoice, MarkInvoicePaid $paid): InvoiceResource
    {
        return new InvoiceResource($paid->handle($invoice, $this->actor($request)));
    }

    /**
     * Take back a payment recorded by mistake.
     *
     * @throws AuthorizationException
     * @throws ModelNotFoundException
     * @throws InvalidTransition
     */
    public function unmarkPaid(Request $request, int $invoice, UnmarkInvoicePaid $unpaid): InvoiceResource
    {
        return new InvoiceResource($unpaid->handle($invoice, $this->actor($request)));
    }

    /**
     * Void an unpaid invoice.
     *
     * Its order goes back to `shipped` and can be invoiced again.
     *
     * @throws AuthorizationException
     * @throws ModelNotFoundException
     * @throws InvalidTransition
     */
    public function void(ReasonRequest $request, int $invoice, VoidInvoice $void): InvoiceResource
    {
        return new InvoiceResource($void->handle($invoice, $request->string('reason')->toString(), $this->actor($request)));
    }
}
