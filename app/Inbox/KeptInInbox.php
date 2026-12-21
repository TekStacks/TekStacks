<?php

namespace App\Inbox;

/**
 * A notification whose mail goes to the recipient's Inbox while the install's mail is off, rather than nowhere. Never
 * for a secret (a sign in code, an email change code, a password reset or invite link): those flows take their no-mail
 * way, and nothing secret is kept at rest.
 */
interface KeptInInbox {}
