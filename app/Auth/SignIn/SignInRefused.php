<?php

namespace App\Auth\SignIn;

use RuntimeException;

/** The sign in has to start again from the password (expired, burned, refused). The message is safe to show. */
class SignInRefused extends RuntimeException {}
