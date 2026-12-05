<?php

namespace Modules\Identity\Enums;

enum Permission: string
{
    case UsersView = 'users.view';
    case UsersSuspend = 'users.suspend';
    case UsersActivate = 'users.activate';
    case UsersReleaseMobile = 'users.release_mobile';
}
