<?php

namespace App\Auth\SignIn;

enum SignInCodeCheck: string
{
    case Passed = 'passed';
    case Failed = 'failed';
    case Burned = 'burned';
    case Expired = 'expired';
    case Unavailable = 'unavailable';
}
