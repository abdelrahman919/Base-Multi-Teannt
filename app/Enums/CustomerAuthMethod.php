<?php

namespace App\Enums;

enum CustomerAuthMethod: string
{
    case EMAIL_PASSWORD = 'email_password';
    case OTP            = 'otp';    // Block 7 — not yet implemented
    case GOOGLE         = 'google'; // future
    case APPLE          = 'apple';  // future
}
