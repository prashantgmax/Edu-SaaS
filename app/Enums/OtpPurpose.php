<?php

namespace App\Enums;

/**
 * Every OTP is bound to exactly one purpose (roadmap Phase 3). A code issued
 * for one purpose can never be used for another.
 *
 * "login" is reserved: members log in with a password (C-20); OTP-only login
 * is not enabled unless confirmed.
 */
enum OtpPurpose: string
{
    case Registration = 'registration';
    case Login = 'login';
    case PasswordReset = 'password_reset';
    case VotingStepUp = 'voting_step_up';
    case AdminMfa = 'admin_mfa';
}
