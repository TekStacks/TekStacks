<?php

namespace App\Providers;

use App\Auth\PlatformStaff;
use Illuminate\Support\Facades\Gate;
use Laravel\Horizon\Horizon;
use Laravel\Horizon\HorizonApplicationServiceProvider;

class HorizonServiceProvider extends HorizonApplicationServiceProvider
{
    public function boot(): void
    {
        parent::boot();
    }

    /**
     * Outside local, Horizon is for platform staff only, signed in on the admin host with their own guard. A company
     * user never passes, and without the platform admin package nobody does.
     */
    protected function gate(): void
    {
        Gate::define('viewHorizon', fn ($user = null) => $user instanceof PlatformStaff);
    }
}
