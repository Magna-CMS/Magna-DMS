<?php

declare(strict_types=1);

namespace Magna\Dms\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class WorkspaceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return ['name' => ['required', 'string', 'max:200']];
    }

    public function name(): string
    {
        $value = $this->input('name');

        return is_string($value) ? trim($value) : '';
    }
}
