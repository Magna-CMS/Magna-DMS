<?php

declare(strict_types=1);

namespace Magna\Dms\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class UpdateDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'title' => ['sometimes', 'required', 'string', 'max:250'],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'expires_at' => ['sometimes', 'nullable', 'date'],
        ];
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        return $this->safe()->only(['title', 'description', 'expires_at']);
    }
}
