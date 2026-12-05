<?php

namespace Modules\Admin\Console;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Modules\Admin\Services\AdminService;

#[Signature('admin:create-first')]
#[Description('Create the first Super Admin from FIRST_ADMIN_* in .env. Does nothing if an Admin already exists.')]
class CreateFirstAdminCommand extends Command
{
    public function handle(AdminService $admins): int
    {
        if ($admins->exists()) {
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

        $admin = $admins->createFirstSuperAdmin($values);

        $this->info("First Super Admin created: {$admin->email}. Remove FIRST_ADMIN_PASSWORD from .env.");

        return self::SUCCESS;
    }
}
