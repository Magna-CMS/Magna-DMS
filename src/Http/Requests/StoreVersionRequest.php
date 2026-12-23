<?php

declare(strict_types=1);

namespace Magna\Dms\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Magna\Dms\Http\Requests\Concerns\ValidatesUploadedFile;

final class StoreVersionRequest extends FormRequest
{
    use ValidatesUploadedFile;

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'file' => $this->fileRules(),
            'change_summary' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function changeSummary(): ?string
    {
        $value = $this->input('change_summary');

        return is_string($value) ? $value : null;
    }
}
