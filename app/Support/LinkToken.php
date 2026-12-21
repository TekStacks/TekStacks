<?php

namespace App\Support;

use App\Models\User;
use DateTimeInterface;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

/**
 * The one opaque segment an emailed link carries: who it is for, what it is for and until when, encrypted and
 * authenticated with the app key, so the link names nobody and cannot be altered. Bound to the address it was sent to:
 * a changed email kills the link.
 */
class LinkToken
{
    public const INVITATION = 'invitation';

    public const UNSUBSCRIBE = 'unsubscribe';

    public const VERIFY_EMAIL = 'verify-email';

    public const CONFIRM_EMAIL = 'confirm-email';

    public const DOC_UPLOAD = 'doc-upload';

    public const RESET_PASSWORD = 'reset-password';

    public const SECURE_ACCOUNT = 'secure-account';

    /**
     * $secret ties a link to one request, such as one pending email change; the caller keeps only its hash. A model
     * without a public id is named by its key, which the encryption keeps unreadable.
     */
    public static function for(string $purpose, Model $user, ?DateTimeInterface $expires = null, ?string $secret = null): string
    {
        $payload = json_encode(array_filter([
            'p' => $purpose,
            'u' => (string) ($user->public_id ?? $user->getKey()),
            'm' => Str::lower($user->email),
            'x' => $expires?->getTimestamp(),
            's' => $secret,
        ], fn ($v) => $v !== null));

        return rtrim(strtr(Crypt::encryptString($payload), '+/', '-_'), '=');
    }

    /**
     * The user's public_id when the token is genuine, for this purpose, unexpired and the address still matches; null
     * otherwise. The caller looks the user up in its own scope. $evenExpired skips only the expiry check, for a page
     * that says a link expired rather than that it is not a link.
     *
     * @return array{public_id: string, email: string, secret: ?string}|null
     */
    public static function read(string $purpose, string $token, bool $evenExpired = false): ?array
    {
        try {
            $data = json_decode(Crypt::decryptString(strtr($token, '-_', '+/')), true);
        } catch (DecryptException) {
            return null;
        }

        if (! is_array($data) || ($data['p'] ?? null) !== $purpose || ! is_string($data['u'] ?? null) || ! is_string($data['m'] ?? null)) {
            return null;
        }

        if (! $evenExpired && isset($data['x']) && $data['x'] < now()->getTimestamp()) {
            return null;
        }

        return ['public_id' => $data['u'], 'email' => $data['m'], 'secret' => is_string($data['s'] ?? null) ? $data['s'] : null];
    }

    public static function user(string $purpose, string $token, $query = null): ?User
    {
        $claim = self::read($purpose, $token);

        return $claim === null ? null : ($query ?? User::query())
            ->where('public_id', $claim['public_id'])
            ->whereRaw('LOWER(email) = ?', [$claim['email']])
            ->first();
    }
}
