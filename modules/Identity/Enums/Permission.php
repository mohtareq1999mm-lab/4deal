<?php

namespace Modules\Identity\Enums;

enum Permission: string
{
    case UsersView = 'users.view';
    case UsersSuspend = 'users.suspend';
}
