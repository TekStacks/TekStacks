<?php

namespace App\Models;

use App\Audit\Audited;
use App\Auth\Devices\KnownDevices;
use App\Auth\SignIn\SignInGate;
use App\Support\LinkToken;
use App\Tenancy\TenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/** A new sign in notice, whose emailed link can secure the account once within seven days. */
class SignInAlert extends Model
{
    use Audited;

    protected $hidden = ['token_hash'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['signed_in_at' => 'datetime', 'expires_at' => 'datetime', 'used_at' => 'datetime'];
    }

    /**
     * A Secure your account link for a change made in the current session, such as a new email: securing undoes what
     * was added since that session signed in, and puts the email back to $sentTo.
     */
    public static function linkForThisSession(User $user, string $sentTo): string
    {
        $secret = Str::random(48);
        $signedInAt = session(SignInGate::SIGNED_IN_AT_SESSION_KEY);
        $alert = static::create([
            'user_id' => $user->getKey(), 'known_device_id' => KnownDevices::current($user)?->getKey(), 'email' => $sentTo,
            'token_hash' => hash('sha256', $secret), 'ip' => request()->ip(), 'browser' => KnownDevices::current($user)?->label,
            'signed_in_at' => $signedInAt ? Carbon::createFromTimestamp($signedInAt) : now(), 'expires_at' => now()->addDays(7),
        ]);

        return $alert->link($user, $secret);
    }

    /** The emailed Secure your account link: one LinkToken carrying $secret, whose hash names this alert. */
    public function link(User $user, #[\SensitiveParameter] string $secret): string
    {
        return $user->tenant->route('account.secure', ['token' => LinkToken::for(LinkToken::SECURE_ACCOUNT, $user, $this->expires_at, $secret)]);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withoutGlobalScope(TenantScope::class);
    }
}
