<?php

namespace App\Auth\SignIn;

enum SignInOutcome: string
{
    case Completed = 'completed';
    case NeedsSecondStep = 'needs_second_step';
}
