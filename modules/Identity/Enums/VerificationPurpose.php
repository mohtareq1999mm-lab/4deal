<?php

namespace Modules\Identity\Enums;

enum VerificationPurpose: string
{
    case Registration = 'registration';
    case PasswordRecovery = 'password_recovery';
    case AdminSignIn = 'admin_sign_in';
    case EmailChange = 'email_change';
    case AdminInvitation = 'admin_invitation';
}
