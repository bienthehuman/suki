<?php

declare(strict_types=1);

namespace App\Http\Requests\Returns;

use App\Models\OrderReturn;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

final class ReturnableRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('record', OrderReturn::class);
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['order_number' => ['required', 'string', 'max:30']];
    }
}
