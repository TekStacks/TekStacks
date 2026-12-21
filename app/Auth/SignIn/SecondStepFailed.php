<?php

namespace App\Auth\SignIn;

use RuntimeException;

/** A wrong or throttled second step code; the pending sign in survives. The message is safe to show. */
class SecondStepFailed extends RuntimeException {}
