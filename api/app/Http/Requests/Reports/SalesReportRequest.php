<?php

declare(strict_types=1);

namespace App\Http\Requests\Reports;

use App\Actions\Reports\SalesByCustomer;
use App\Auth\Permission;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

final class SalesReportRequest extends FormRequest
{
    public const int MAX_MONTHS = 24;

    /** Refused before the months are read: admins and sales managers only. */
    public function authorize(): bool
    {
        return Gate::allows(Permission::ReportsView->value);
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'from' => ['sometimes', 'date_format:Y-m'],
            'to' => ['sometimes', 'date_format:Y-m'],
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            [$from, $to] = $this->months();
            $span = (int) CarbonImmutable::parse("{$from}-01")->diffInMonths(CarbonImmutable::parse("{$to}-01")) + 1;
            if ($span < 1) {
                $validator->errors()->add('to', 'The last month must not be before the first.');
            } elseif ($span > self::MAX_MONTHS) {
                $validator->errors()->add('to', 'At most '.self::MAX_MONTHS.' months at a time.');
            }
        }];
    }

    /**
     * The months asked for; by default the last 12, this one included (Manila).
     *
     * @return array{string, string}
     */
    public function months(): array
    {
        $now = CarbonImmutable::now(SalesByCustomer::ZONE);

        return [
            $this->string('from', $now->subMonths(11)->format('Y-m'))->toString(),
            $this->string('to', $now->format('Y-m'))->toString(),
        ];
    }
}
