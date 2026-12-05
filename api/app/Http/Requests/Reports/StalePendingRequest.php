<?php

declare(strict_types=1);

namespace App\Http\Requests\Reports;

use App\Auth\Permission;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

final class StalePendingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows(Permission::ReportsView->value);
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['hours' => ['sometimes', 'integer', 'min:1', 'max:720']];
    }

    /** Waiting at least this long; a day by default. */
    public function hours(): int
    {
        return $this->integer('hours', 24);
    }
}
