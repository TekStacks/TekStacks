<?php

namespace App\Api;

use App\Audit\Audit;
use App\Models\ApiToken;
use App\Models\Organization;
use App\Models\User;
use App\Notifications\Api\ApiTokenMade;
use App\Notifications\Api\ApiTokenRevoked;
use App\Notifications\Api\ApiTokenRotated;
use App\Tenancy\Tenancy;
use App\Writes\Authorize;
use App\Writes\Conflict;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Making, renaming, rotating and revoking company tokens. Each needs
 * settings.manage. The actor is a user by type, never an Actor: a token can never make or change a token. Permissions
 * and client are fixed once made, so a token never quietly gains reach. Every Admin is emailed when one is made,
 * rotated or revoked. The step up is the page's, since it lives in the person's session.
 */
final class ApiTokens
{
    /** How long an old secret keeps working after a rotation, in minutes, and how the choice reads. */
    public const ROTATION_OVERLAPS = [0 => 'Stops now', 60 => 'In 1 hour', 1440 => 'In 24 hours', 10080 => 'In 7 days'];

    /**
     * @param  array{name?: mixed, permissions?: mixed, expires_in_days?: mixed}  $data  expires_in_days one of
     *                                                                                   ApiToken::EXPIRIES, or null for never
     * @param  Organization|null  $client  the one client it works in, or null for all clients
     * @return array{0: ApiToken, 1: string} the token, and the token itself, shown once and never stored
     */
    public function make(User $actor, array $data, ?Organization $client = null): array
    {
        Authorize::to($actor, 'settings.manage');
        $tenant = app(Tenancy::class)->tenant();

        $data['name'] = is_string($data['name'] ?? null) ? trim($data['name']) : ($data['name'] ?? null);
        Validator::make($data, [
            'name' => ['required', 'string', 'max:80', Rule::unique('api_tokens', 'name')->where('tenant_id', $tenant->getKey())],
            'permissions' => ['required', 'array', 'min:1'],
            'permissions.*' => ['string', Rule::in(ApiToken::PERMISSIONS)],
            'expires_in_days' => ['nullable', 'integer', Rule::in(ApiToken::EXPIRIES)],
        ], ['name.unique' => 'Another token already has that name.'], ['expires_in_days' => 'expiry'])->validate();

        if ($client !== null && ((int) $client->tenant_id !== (int) $tenant->getKey() || ! $tenant->managesClients())) {
            throw new \LogicException('A token can only be limited to one of this company\'s clients.');
        }

        $plain = ApiToken::generate();
        $token = DB::transaction(function () use ($actor, $data, $client, $plain) {
            $token = new ApiToken(['name' => $data['name']]);
            $token->forceFill([
                'token_hash' => ApiToken::hash($plain),
                'permissions' => ApiToken::complete($data['permissions']),
                'organization_id' => $client?->getKey(),
                'created_by_user_id' => $actor->getKey(),
                'expires_at' => isset($data['expires_in_days']) ? now()->addDays((int) $data['expires_in_days']) : null,
            ])->save();

            return $token;
        });

        Notification::send($tenant->admins()->get(), new ApiTokenMade($token, $actor));

        return [$token, $plain];
    }

    /** The name is the only thing that changes after a token is made. */
    public function rename(User $actor, ApiToken $token, mixed $name): ApiToken
    {
        Authorize::to($actor, 'settings.manage');

        $name = is_string($name) ? trim($name) : $name;
        Validator::make(['name' => $name], [
            'name' => ['required', 'string', 'max:80', Rule::unique('api_tokens', 'name')->where('tenant_id', $token->tenant_id)->ignore($token->getKey())],
        ], ['name.unique' => 'Another token already has that name.'])->validate();

        $token->update(['name' => $name]);

        return $token;
    }

    /**
     * A new secret for the same token: its id, name, permissions, client, expiry and history stay. The old secret keeps
     * working for $overlapMinutes (one of ROTATION_OVERLAPS; 0 stops it now), so an integration can switch without
     * downtime. Returns the new secret, shown once.
     */
    public function rotate(User $actor, ApiToken $token, mixed $overlapMinutes = 1440): string
    {
        Authorize::to($actor, 'settings.manage');
        Validator::make(['overlap' => $overlapMinutes], ['overlap' => ['required', 'integer', Rule::in(array_keys(self::ROTATION_OVERLAPS))]])->validate();
        if (! $token->isUsable()) {
            throw new Conflict($token->isRevoked() ? 'A revoked token cannot be rotated.' : 'An expired token cannot be rotated.');
        }

        $overlap = (int) $overlapMinutes;
        $plain = ApiToken::generate();
        DB::transaction(function () use ($token, $plain, $overlap) {
            $token->forceFill([
                'previous_token_hash' => $overlap > 0 ? $token->token_hash : null,
                'previous_expires_at' => $overlap > 0 ? now()->addMinutes($overlap) : null,
                'token_hash' => ApiToken::hash($plain),
                'rotated_at' => now(),
            ])->saveQuietly();
            // One entry for the rotation, naming the overlap; the hashes are never logged.
            Audit::record('api_token', 'token_rotated', $token, [
                'name' => $token->name,
                'overlap' => self::ROTATION_OVERLAPS[$overlap],
                'old_secret_until' => $token->previous_expires_at?->toIso8601String(),
            ]);
        });

        Notification::send(app(Tenancy::class)->tenant()->admins()->get(), new ApiTokenRotated($token, $actor));

        return $plain;
    }

    /** Immediate: the next request with it, or with an old secret still in its overlap, is refused. It stays listed. */
    public function revoke(User $actor, ApiToken $token): ApiToken
    {
        Authorize::to($actor, 'settings.manage');
        if ($token->isRevoked()) {
            throw new Conflict('This token is already revoked.');
        }

        $token->forceFill(['revoked_at' => now(), 'revoked_by_user_id' => $actor->getKey(), 'previous_token_hash' => null, 'previous_expires_at' => null])->save();

        Notification::send(app(Tenancy::class)->tenant()->admins()->get(), new ApiTokenRevoked($token, $actor));

        return $token;
    }
}
