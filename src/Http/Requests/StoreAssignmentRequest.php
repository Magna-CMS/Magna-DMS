<?php

declare(strict_types=1);

namespace Magna\Dms\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Magna\Dms\Support\AssignmentPermission;

final class StoreAssignmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'user_id' => ['required', 'string', 'max:40'],
            'permission' => ['required', Rule::enum(AssignmentPermission::class)],
        ];
    }

    public function userId(): string
    {
        $value = $this->input('user_id');

        return is_string($value) ? $value : '';
    }

    public function permission(): AssignmentPermission
    {
        return AssignmentPermission::from($this->string('permission')->toString());
    }
}
