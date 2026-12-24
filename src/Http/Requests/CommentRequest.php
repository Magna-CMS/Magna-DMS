<?php

declare(strict_types=1);

namespace Magna\Dms\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Create and edit share this request: a body and the member ids it names. */
final class CommentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'body' => ['required', 'string', 'max:5000'],
            'mentions' => ['sometimes', 'array', 'max:50'],
            'mentions.*' => ['string', 'max:40'],
        ];
    }

    public function body(): string
    {
        $value = $this->input('body');

        return is_string($value) ? trim($value) : '';
    }

    /** @return list<string> */
    public function mentions(): array
    {
        $value = $this->input('mentions');

        return is_array($value) ? array_values(array_filter($value, is_string(...))) : [];
    }
}
