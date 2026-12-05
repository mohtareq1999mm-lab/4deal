<?php

namespace Modules\Admin\Console;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Modules\Admin\Models\Admin;
use Spatie\Permission\Models\Role;

#[Signature('admin:create-first')]
#[Description('Create the first Super Admin from FIRST_ADMIN_* in .env. Does nothing if an Admin already exists.')]
class CreateFirstAdminCommand extends Command
{
    public function handle(): int
    {
        if (Admin::query()->exists()) {
            $this->info('An Admin already exists. Nothing to do.');

            return self::SUCCESS;
        }

        $values = config('admin.first_super_admin');
        $validator = Validator::make($values, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'min:12'],
        ]);

        if ($validator->fails()) {
            $this->error(implode(' ', $validator->errors()->all()));

            return self::FAILURE;
        }

        $admin = Admin::create($values + ['must_change_password' => true]);
        $admin->assignRole(Role::findOrCreate('super-admin', 'admin'));

        $this->info("First Super Admin created: {$admin->email}. Remove FIRST_ADMIN_PASSWORD from .env.");

        return self::SUCCESS;
    }
}
