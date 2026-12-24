<?php

declare(strict_types=1);

namespace Magna\Dms\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Magna\Dms\Support\FolderStatus;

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
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'status' => ['sometimes', Rule::enum(FolderStatus::class)],
            'starts_at' => ['sometimes', 'nullable', 'date'],
            'expires_at' => ['sometimes', 'nullable', 'date', 'after_or_equal:starts_at'],
        ];
    }

    public function name(): string
    {
        $value = $this->input('name');

        return is_string($value) ? trim($value) : '';
    }

    /**
     * The project-page fields the caller actually sent; absent keys stay untouched.
     *
     * @return array<string, mixed>
     */
    public function metadata(): array
    {
        return $this->safe()->only(['description', 'status', 'starts_at', 'expires_at']);
    }

    public function parentId(): ?string
    {
        $value = $this->input('parent_id');

        return is_string($value) && $value !== '' ? $value : null;
    }
}
