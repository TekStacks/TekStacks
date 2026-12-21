<?php

use App\Models\User;
use App\Tenancy\Tenancy;
use Illuminate\Support\Facades\Broadcast;

// One Reverb app serves every company, so channels are authorized only through broadcasting.auth inside the signed in
// tenant group (routes/web.php), after ResolveTenant. Names carry public ids, never integer keys.

Broadcast::channel('users.{publicId}', fn (User $user, string $publicId) => $user->public_id === $publicId);

// Only what everyone signed in to the company may see goes on this channel.
Broadcast::channel('tenants.{publicId}', function (User $user, string $publicId) {
    $tenancy = app(Tenancy::class);

    return $tenancy->initialized() && $tenancy->tenant()->public_id === $publicId
        && (int) $user->tenant_id === (int) $tenancy->tenant()->getKey();
});
