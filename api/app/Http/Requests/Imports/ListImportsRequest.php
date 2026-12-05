<?php

declare(strict_types=1);

namespace App\Http\Requests\Imports;

use App\Models\ImportRun;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

final class ListImportsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('viewAny', ImportRun::class);
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'limit' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'cursor' => ['sometimes', 'string', 'max:1000'],
        ];
    }
}
