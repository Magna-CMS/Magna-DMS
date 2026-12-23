<?php

declare(strict_types=1);

namespace Magna\Dms\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Magna\Dms\Http\Requests\Concerns\ValidatesUploadedFile;

final class UploadDocumentRequest extends FormRequest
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
            'title' => ['nullable', 'string', 'max:250'],
            'description' => ['nullable', 'string', 'max:5000'],
        ];
    }

    public function titleInput(): ?string
    {
        $value = $this->input('title');

        return is_string($value) ? $value : null;
    }

    public function descriptionInput(): ?string
    {
        $value = $this->input('description');

        return is_string($value) ? $value : null;
    }
}
