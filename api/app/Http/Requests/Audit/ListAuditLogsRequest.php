<?php

declare(strict_types=1);

namespace App\Http\Requests\Audit;

use App\Models\AuditLog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

final class ListAuditLogsRequest extends FormRequest
{
    /** Refused before the filters are read: admins only. */
    public function authorize(): bool
    {
        return Gate::allows('viewAny', AuditLog::class);
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'limit' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'cursor' => ['sometimes', 'string', 'max:1000'],
            'subject_type' => ['sometimes', 'string', 'max:100', 'regex:/^[a-z_]+$/'],
            'subject_id' => ['sometimes', 'integer', 'min:1', 'max:'.PHP_INT_MAX],
            'actor_id' => ['sometimes', 'integer', 'min:1', 'max:'.PHP_INT_MAX],
            // An exact action ("order.cancelled"), or everything about one kind of record ("order.").
            'action' => ['sometimes', 'string', 'max:100', 'regex:/^[a-z_]+\.([a-z_]+)?$/'],
        ];
    }
}
