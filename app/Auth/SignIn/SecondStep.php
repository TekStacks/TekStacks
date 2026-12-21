<?php

namespace App\Auth\SignIn;

enum SecondStep: string
{
    case None = 'none';
    case Totp = 'totp';
    case EmailedCode = 'emailed_code';
    case Passkey = 'passkey';
}
