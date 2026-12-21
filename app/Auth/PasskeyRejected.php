<?php

namespace App\Auth;

use RuntimeException;

/** A passkey ceremony that did not succeed, with a message safe to show the person. */
class PasskeyRejected extends RuntimeException {}
