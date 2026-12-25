<?php

namespace App\Models;

use App\Audit\Audited;
use App\Auth\Actor;
use App\Auth\Permissions;
use App\Http\Resources\ApiPrincipal;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\Concerns\BelongsToTenant;
use App\Tenancy\TenantScope;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * A company token for the public API. Not a user: an Admin makes it with its own permissions, for all clients or one,
 * and the write classes ask it can() as they ask a user. Only the SHA-256 of the token is stored; the token itself is
 * shown once. Permissions and client never change after it is made.
 */
class ApiToken extends Model implements Actor, ApiPrincipal
{
    use HasPublicId;

    public const PUBLIC_ID_PREFIX = 'tok';

    use Audited;
    use BelongsToTenant;

    /** What starts every token, so secret scanners recognize a leaked one. */
    public const PREFIX = 'tks_';

    /**
     * What a token may be given: the stacks' permissions, the lists Configure manages (catalog.manage, tags.manage),
     * links.manage and incoming.review. Never an Admin only permission, another Configure one (checklist templates,
     * clients), changes.approve, assets.delete, imports.run, sources.manage, the device library's or the Vault's.
     */
    public const PERMISSIONS = [
        'assets.view', 'assets.create', 'assets.update', 'assets.assign', 'assets.dispose',
        'employees.view', 'employees.manage',
        'services.view', 'services.manage',
        'licenses.view', 'licenses.manage',
        'network.view', 'network.manage',
        'docs.view', 'docs.manage',
        'files.view', 'files.manage',
        'checklists.view', 'checklists.manage', 'checklists.templates',
        'changes.view', 'changes.manage',
        'tasks.manage',
        'catalog.manage', 'tags.manage',
        'links.manage',
        'incoming.review',
    ];

    /** Expiry choices in days; null is never. */
    public const EXPIRIES = [30, 90, 365];

    protected $fillable = ['name'];

    protected $hidden = ['token_hash', 'previous_token_hash'];

    /** Written at most once a minute by the API itself, not a change anyone made. */
    protected array $auditExcept = ['last_used_at', 'last_used_ip'];

    protected function casts(): array
    {
        return [
            'permissions' => 'array',
            'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
            'previous_expires_at' => 'datetime',
            'rotated_at' => 'datetime',
            'last_used_at' => 'datetime',
        ];
    }

    /** A new token: `tks_` and 40 random characters. */
    public static function generate(): string
    {
        return self::PREFIX.Str::random(40);
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    /**
     * The token a bearer value names, in any company: platform code, so TenantScope is removed by name. Its current
     * secret, or the one it was rotated from while that still works. Null when it is unknown; expiry and revocation
     * are the caller's to check.
     */
    public static function findByToken(string $token): ?self
    {
        if (! str_starts_with($token, self::PREFIX) || strlen($token) !== strlen(self::PREFIX) + 40) {
            return null;
        }
        $hash = self::hash($token);

        return self::withoutGlobalScope(TenantScope::class)->where('token_hash', $hash)->first()
            ?? self::withoutGlobalScope(TenantScope::class)->where('previous_token_hash', $hash)->where('previous_expires_at', '>', now())->first();
    }

    /** The secret it was rotated from still works, until previous_expires_at. */
    public function inOverlap(): bool
    {
        return $this->previous_token_hash !== null && $this->previous_expires_at !== null && $this->previous_expires_at->isFuture();
    }

    /**
     * A chosen set limited to what a token may hold, with what each requires added (editing needs seeing).
     *
     * @param  list<string>  $chosen
     * @return list<string>
     */
    public static function complete(array $chosen): array
    {
        return array_values(array_intersect(Permissions::complete(array_values(array_intersect($chosen, self::PERMISSIONS))), self::PERMISSIONS));
    }

    /**
     * Holds every one of the abilities. Only the token's own permissions count, completed with what they require and
     * limited again to what a token may hold, so a stored list can never grant more. Policy style checks with a
     * model argument are not permissions and grant nothing.
     *
     * @param  iterable<string>|string  $abilities
     * @param  array<mixed>|mixed  $arguments
     */
    public function can($abilities, $arguments = []): bool
    {
        $held = $this->permissions();
        $abilities = is_string($abilities) ? [$abilities] : collect($abilities)->all();

        return $abilities !== [] && collect($abilities)->every(fn ($ability) => is_string($ability) && in_array($ability, $held, true));
    }

    public function isRevoked(): bool
    {
        return $this->revoked_at !== null;
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function isUsable(): bool
    {
        return ! $this->isRevoked() && ! $this->isExpired();
    }

    /** @return BelongsTo<Organization, $this> the one client it works in, or none for all clients */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return BelongsTo<User, $this> */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function revokedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revoked_by_user_id');
    }

    public function publicId(): string
    {
        return (string) $this->public_id;
    }

    public function name(): string
    {
        return (string) $this->getAttribute('name');
    }

    /** @return list<string> */
    public function permissions(): array
    {
        return self::complete($this->getAttribute('permissions') ?? []);
    }

    public function client(): ?Organization
    {
        return $this->organization_id === null ? null : $this->organization;
    }

    public function expiresAt(): ?DateTimeInterface
    {
        return $this->expires_at;
    }

    /** How the activity log and custody notes name it. */
    public function label(): string
    {
        return 'API token '.$this->getAttribute('name');
    }

    /**
     * A note on a record that keeps a user but no token (a custody holding, a revision, a file version): as given, or
     * for a token its name first, since no user is recorded.
     */
    public static function noteFor(?Actor $actor, ?string $note): ?string
    {
        if (! $actor instanceof self) {
            return $note;
        }

        return $actor->label().(filled($note) ? ': '.$note : '');
    }
}
