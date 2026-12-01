<?php

declare(strict_types=1);

namespace App\Http\Requests\PickLists;

use App\Domain\Orders\PickListStatus;
use App\Http\Pagination\CursorPage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ListRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'limit' => ['sometimes', 'integer', 'min:1', 'max:'.CursorPage::MAX_LIMIT],
            'cursor' => ['sometimes', 'string', 'max:1000'],
            'assigned' => ['sometimes', 'string', 'in:me,none'],
            'status' => ['sometimes', Rule::enum(PickListStatus::class)],
        ];
    }
}
