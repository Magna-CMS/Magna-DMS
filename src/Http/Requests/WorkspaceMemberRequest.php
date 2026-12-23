<?php

declare(strict_types=1);

namespace Magna\Dms\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Magna\Dms\Tenancy\WorkspaceRole;

/** Adding a member (email + role) and changing a role (role) share this request. */
final class WorkspaceMemberRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'email' => [$this->isMethod('post') ? 'required' : 'prohibited', 'string', 'email', 'max:255'],
            'role' => ['required', 'string', Rule::in(array_map(static fn (WorkspaceRole $role): string => $role->value, WorkspaceRole::cases()))],
        ];
    }

    public function email(): string
    {
        $value = $this->input('email');

        return is_string($value) ? strtolower(trim($value)) : '';
    }

    public function role(): WorkspaceRole
    {
        $value = $this->input('role');

        return is_string($value) ? (WorkspaceRole::tryFrom($value) ?? WorkspaceRole::Member) : WorkspaceRole::Member;
    }
}
