<?php

declare(strict_types=1);

namespace App\Http\Requests\Invoices;

use App\Domain\Invoices\InvoiceStatus;
use App\Http\Pagination\CursorPage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ListInvoicesRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'limit' => ['sometimes', 'integer', 'min:1', 'max:'.CursorPage::MAX_LIMIT],
            'cursor' => ['sometimes', 'string', 'max:1000'],
            'status' => ['sometimes', Rule::enum(InvoiceStatus::class)],
            'customer_id' => ['sometimes', 'integer', 'min:1'],
        ];
    }
}
