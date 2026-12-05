<?php

namespace Modules\Authorization\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Role;

class RoleRequest extends FormRequest
{
    /**
     * Role names are Arabic only in Release 1.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $role = $this->route('role');

        return [
            'name' => [
                'required', 'string', 'max:100', 'regex:/^[\p{Arabic}0-9\s]+$/u',
                Rule::unique('roles', 'name')->where('guard_name', 'admin')->ignore($role instanceof Role ? $role->id : null),
            ],
        ];
    }
}
