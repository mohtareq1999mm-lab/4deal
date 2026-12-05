<?php

namespace Modules\Admin\Enums;

enum AdminStatus: string
{
    case Invited = 'invited';
    case Active = 'active';
    case Deactivated = 'deactivated';
}
