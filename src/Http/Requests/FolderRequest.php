<?php

declare(strict_types=1);

namespace Magna\Dms\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Create (name + optional parent) and rename (name) share this request. */
final class FolderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:200'],
            'parent_id' => ['nullable', 'string', 'size:26'],
        ];
    }

    public function name(): string
    {
        $value = $this->input('name');

        return is_string($value) ? trim($value) : '';
    }

    public function parentId(): ?string
    {
        $value = $this->input('parent_id');

        return is_string($value) && $value !== '' ? $value : null;
    }
}
