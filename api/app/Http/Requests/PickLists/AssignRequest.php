<?php

declare(strict_types=1);

namespace App\Http\Requests\PickLists;

use Illuminate\Foundation\Http\FormRequest;

final class AssignRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['user_id' => ['required', 'integer', 'min:1']];
    }
}
