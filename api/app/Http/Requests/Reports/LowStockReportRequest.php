<?php

declare(strict_types=1);

namespace App\Http\Requests\Reports;

use App\Auth\Permission;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

final class LowStockReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows(Permission::ReportsView->value);
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['warehouse_id' => ['sometimes', 'integer', 'exists:warehouses,id']];
    }
}
