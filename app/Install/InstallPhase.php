<?php

namespace App\Install;

/** What this install serves, decided once per request by InstallWindow. */
enum InstallPhase
{
    /** The app itself: the install is sealed, or a configured database with no install token in sight. */
    case Live;

    /** Every page shows the token gate: unsealed, with an install token on disk. */
    case Gate;

    /** Every page shows the static page saying to run tekstacks:install: unsealed, no token, no database configured. */
    case Welcome;
}
