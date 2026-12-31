<?php

namespace App\Models;

use App\Audit\Audited;
use App\Auth\Actor;
use App\Auth\TwoFactor\HasTotp;
use App\Demo\Demo;
use App\Events\UserDeactivated;
use App\Events\UserDeleted;
use App\Events\UserRolesChanged;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\Concerns\BelongsToTenant;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Hash;
use Laravel\Passkeys\Contracts\PasskeyUser;
use Laravel\Passkeys\PasskeyAuthenticatable;
use LogicException;
use Spatie\Permission\Traits\HasRoles;

/**
 * Someone who signs in to a tenant. Scoped like any tenant data, so a login
 * or a session on one tenant's host can never find another tenant's user.
 * Platform staff are not users; they are admins, with their own guard.
 */
class User extends Authenticatable implements Actor, MustVerifyEmail, PasskeyUser
{
    use HasPublicId;
    use PasskeyAuthenticatable;

    public const PUBLIC_ID_PREFIX = 'usr';

    use Audited;
    use BelongsToTenant;

    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    use HasRoles {
        assignRole as private assignRoleUnchecked;
        syncRoles as private syncRolesUnchecked;
    }
    use HasTotp;

    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    protected $attributes = ['incoming_digest' => true];

    protected $hidden = [
        'calendar_token_hash',
        'password',
        'remember_token', 'two_factor_secret', 'two_factor_recovery_codes', 'pending_email_code', 'invitation_link_hash'];

    /**
     * Changes the audit log would only fill with noise. Sign ins are logged
     * as auth events instead. equipment_reminded_on is equipment:remind's once a day guard.
     *
     * @var list<string>
     */
    protected array $auditExcept = ['last_login_at', 'pending_email', 'pending_email_code', 'pending_email_expires_at', 'pending_email_attempts', 'equipment_reminded_on', 'invitation_link_hash'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'equipment_reminders' => 'boolean',
            'incoming_digest' => 'boolean',
            'equipment_reminded_on' => 'date',
            'deactivated_at' => 'datetime',
            'pending_email_expires_at' => 'datetime',
            'session_generation' => 'integer',
            'password_sign_in_suspended_at' => 'datetime',
            'two_factor_confirmed_at' => 'datetime',
            'password' => 'hashed',
            'recent_organization_ids' => 'array',
        ];
    }

    protected static function booted(): void
    {
        // The public demo's shared users keep their login whatever a page allows (config/demo.php). demo:reset removes
        // them through CompanyDeleter, which never loads the model, so this does not stand in its way.
        static::updating(function (self $user) {
            if (Demo::protects($user) && (
                $user->isDirty('email', 'deactivated_at')
                || ($user->isDirty('password') && ! Hash::check(Demo::PASSWORD, (string) $user->password))
            )) {
                throw new LogicException('The demo user\'s login cannot be changed.');
            }
        });
        // A former email belongs to the placeholder Release email set. Any other change of email
        // (a directory, a confirmed
        // change, a sign in) ends it, so a user who leaves again can be released again and nobody is offered it back.
        static::saving(function (self $user) {
            if ($user->isDirty('email') && ! $user->isDirty('former_email') && $user->former_email !== null) {
                $user->former_email = null;
            }
        });
        static::deleting(function (self $user) {
            if (Demo::protects($user)) {
                throw new LogicException('The demo user cannot be deleted.');
            }
        });
        // Modules remove what was still issued to the person (their assistants' tokens, MCP).
        static::deleted(fn (self $user) => UserDeleted::dispatch($user));
        // Turned off, by an Admin, a directory or anything else: modules end what the person had open
        // (their assistants, MCP).
        static::updated(function (self $user) {
            if ($user->wasChanged('deactivated_at') && $user->deactivated_at !== null) {
                UserDeactivated::dispatch($user);
            }
        });
    }

    /** Puts a client first in this user's recent list, keeping the last five. Not audited: it is a preference. */
    public function rememberOrganization(Organization $organization): void
    {
        $recent = collect($this->recent_organization_ids ?? [])->reject(fn ($id) => (int) $id === (int) $organization->getKey());

        $this->forceFill(['recent_organization_ids' => $recent->prepend($organization->getKey())->take(5)->values()->all()])->saveQuietly();
    }

    /** The client this user last worked in, or null when none in their recent list is left. */
    public function lastOrganization(): ?Organization
    {
        $recent = $this->recent_organization_ids ?? [];

        return Organization::whereKey($recent)->get()->sortBy(fn (Organization $organization) => array_search($organization->getKey(), $recent))->first();
    }

    /**
     * laravel-permission will write a role from another tenant into this
     * user's tenant without complaint. Refuse it here instead.
     */
    public function assignRole(...$roles): static
    {
        $this->ensureRolesAreThisTenants($roles);

        return $this->assignRoleUnchecked(...$roles);
    }

    public function syncRoles(...$roles): static
    {
        $this->ensureRolesAreThisTenants($roles);
        $this->syncRolesUnchecked(...$roles);
        // A new role may take permissions away: modules end what they may no longer have (their assistants, MCP).
        if ($this->exists) {
            UserRolesChanged::dispatch($this);
        }

        return $this;
    }

    private function ensureRolesAreThisTenants(array $roles): void
    {
        foreach (collect($roles)->flatten() as $role) {
            $role = match (true) {
                $role instanceof Role => $role,
                is_int($role) || ctype_digit((string) $role) => Role::find($role),
                default => null, // a name is looked up within the current tenant by the package
            };

            if ($role !== null && ((int) $role->tenant_id !== (int) $this->tenant_id || (int) $role->tenant_id !== (int) getPermissionsTeamId())) {
                throw new LogicException("Role {$role->name} belongs to another tenant.");
            }
        }
    }

    /**
     * Broadcast notifications go to users.{public_id}, so Laravel's default App.Models.User.{id} channel, named by the
     * integer key, is never used (routes/channels.php).
     */
    public function receivesBroadcastNotificationsOn(): string
    {
        return 'users.'.$this->public_id;
    }

    /** A presence channel names its members by public id, never the integer key. */
    public function getAuthIdentifierForBroadcasting(): string
    {
        return $this->public_id;
    }

    public function isActive(): bool
    {
        return $this->deactivated_at === null;
    }

    /** The company's only active Admin: never turned off or demoted, so someone is always in charge. */
    public function isLastActiveAdmin(): bool
    {
        if (! $this->isActive() || $this->tenant === null) {
            return false;
        }
        $admins = $this->tenant->admins()->pluck('id');

        return $admins->count() === 1 && (int) $admins->first() === (int) $this->getKey();
    }

    /**
     * Unlinks the sign in account. The provider stays while its directory still provisions the account or created it.
     *
     * @return array<string, ?string>
     */
    public function unlinkedIdentity(): array
    {
        return ['external_id' => null, 'identity_issuer' => null, 'identity_email' => null, 'identity_username' => null,
            'identity_provider' => $this->provisioning_id !== null || $this->identity_source !== null ? $this->identity_provider : null];
    }

    /** Invited and has not yet set a password or linked a sign in provider. */
    public function isInvitationPending(): bool
    {
        return $this->invited_by_user_id !== null && $this->password === null && $this->external_id === null;
    }

    /**
     * Whether an invitation link's secret is the newest one (MakeInvitationLink). Once a join link was copied, only
     * that link opens the invitation. With no copied link current, only a mailed link (which carries no secret) does,
     * so a resend voids every copied link.
     */
    public function invitationLinkIsCurrent(?string $secret): bool
    {
        if ($this->invitation_link_hash === null) {
            return $secret === null;
        }

        return $secret !== null && hash_equals($this->invitation_link_hash, hash('sha256', $secret));
    }

    /**
     * A password sign in needs a password (users only a provider or directory signs in have none) and an active
     * account.
     */
    public function canSignInWithPassword(): bool
    {
        return filled($this->password) && $this->isActive();
    }

    /** A paused password sign in: `ceiling` refuses unknown browsers, `owner` refuses every one. */
    public function refusesPasswordSignIn(bool $fromKnownDevice): bool
    {
        return match ($this->password_sign_in_suspension_reason) {
            'owner' => true,
            'ceiling' => ! $fromKnownDevice,
            default => false,
        };
    }

    /** @return HasMany<UserNotification, $this> the bell's notifications, newest first */
    public function inAppNotifications(): HasMany
    {
        return $this->hasMany(UserNotification::class)->latest()->latest('id');
    }

    public function unreadInAppNotificationCount(): int
    {
        return $this->hasMany(UserNotification::class)->whereNull('read_at')->count();
    }

    /** @return HasMany<Passkey, $this> */
    public function passkeys(): HasMany
    {
        return $this->hasMany(Passkey::class, 'user_id');
    }

    public function getPasskeyDisplayName(): string
    {
        return $this->name ?: $this->email;
    }
}
