<?php

namespace Modules\Admin\Enums;

enum Permission: string
{
    case AssignRoles = 'admins.assign_roles';
    case Invite = 'admins.invite';
    case Deactivate = 'admins.deactivate';
    case View = 'admins.view';
}
