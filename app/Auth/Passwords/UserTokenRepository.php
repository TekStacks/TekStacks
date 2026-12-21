<?php

namespace App\Auth\Passwords;

use Illuminate\Auth\Passwords\DatabaseTokenRepository;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\CanResetPassword;
use Illuminate\Support\Carbon;

/**
 * Password reset tokens keyed by the person rather than their address, so the same address in two companies has two
 * tokens and two throttles.
 */
class UserTokenRepository extends DatabaseTokenRepository
{
    public function create(CanResetPassword $user)
    {
        $this->deleteExisting($user);
        $token = $this->createNewToken();
        $this->getTable()->insert(['user_id' => $this->key($user), 'token' => $this->hasher->make($token), 'created_at' => new Carbon]);

        return $token;
    }

    public function exists(CanResetPassword $user, #[\SensitiveParameter] $token)
    {
        $record = $this->record($user);

        return $record !== null && ! $this->tokenExpired($record->created_at) && $this->hasher->check($token, $record->token);
    }

    public function recentlyCreatedToken(CanResetPassword $user)
    {
        $record = $this->record($user);

        return $record !== null && $this->tokenRecentlyCreated($record->created_at);
    }

    protected function deleteExisting(CanResetPassword $user)
    {
        return $this->getTable()->where('user_id', $this->key($user))->delete();
    }

    private function record(CanResetPassword $user): ?object
    {
        return $this->getTable()->where('user_id', $this->key($user))->first();
    }

    private function key(CanResetPassword $user): int
    {
        /** @var Authenticatable $user */
        return (int) $user->getAuthIdentifier();
    }
}
