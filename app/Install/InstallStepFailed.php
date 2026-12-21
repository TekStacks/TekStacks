<?php

namespace App\Install;

use RuntimeException;

/** An installer step that could not finish. Its message is written for the self-hoster and is safe to show them. */
class InstallStepFailed extends RuntimeException {}
