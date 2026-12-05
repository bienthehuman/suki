<?php

declare(strict_types=1);

namespace App\Http\Requests\Imports;

use App\Models\ImportRun;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

final class ImportProductsRequest extends FormRequest
{
    /** Refused before the file is looked at: admins only. */
    public function authorize(): bool
    {
        return Gate::allows('create', ImportRun::class);
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            // 10,000 rows of products fit well inside 5 MB.
            'file' => ['required', 'file', 'max:5120', 'mimetypes:text/csv,text/plain,application/csv,application/vnd.ms-excel'],
        ];
    }
}
