<?php

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * The free trial's terms changed (TrialTerms), such as its length or plans. Whatever shows the trial hears it here,
 * like the marketing site purging its cached pages. The billing package dispatches it; the core never does, since the
 * community edition has no trial.
 *
 * @api
 */
class TrialTermsChanged
{
    use Dispatchable;
}
