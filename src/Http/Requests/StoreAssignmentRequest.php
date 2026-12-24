<?php

declare(strict_types=1);

namespace Magna\Dms\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Magna\Dms\Support\AssignmentPermission;

final class StoreAssignmentRequest extends FormRequest
{
    /** @var array<string, AssignmentPermission> */
    private const ROLES = [
        'viewer' => AssignmentPermission::View,
        'editor' => AssignmentPermission::Edit,
        'manager' => AssignmentPermission::Manage,
    ];

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'user_id' => ['required', 'string', 'max:40'],
            'permission' => ['required_without:role', Rule::enum(AssignmentPermission::class)],
            // The grant vocabulary of the app: viewer, editor, manager.
            'role' => ['required_without:permission', Rule::in(array_keys(self::ROLES))],
            'expires_at' => ['nullable', 'date', 'after:now'],
        ];
    }

    public function userId(): string
    {
        $value = $this->input('user_id');

        return is_string($value) ? $value : '';
    }

    public function permission(): AssignmentPermission
    {
        $role = $this->input('role');

        if (is_string($role) && isset(self::ROLES[$role]) && ! $this->filled('permission')) {
            return self::ROLES[$role];
        }

        return AssignmentPermission::from($this->string('permission')->toString());
    }

    public function expiresAt(): ?Carbon
    {
        $value = $this->input('expires_at');

        return is_string($value) && $value !== '' ? Carbon::parse($value) : null;
    }
}
