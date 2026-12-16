<?php

namespace Modules\Audit\Enums;

enum ActorType: string
{
    case Admin = 'admin';
    case System = 'system';
    case User = 'user';
}
