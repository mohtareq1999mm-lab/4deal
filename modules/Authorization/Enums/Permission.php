<?php

namespace Modules\Authorization\Enums;

enum Permission: string
{
    case RolesManage = 'roles.manage';
    case DocsView = 'docs.view';
}
