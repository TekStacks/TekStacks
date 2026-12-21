<?php

namespace App\Models;

use App\Audit\Audited;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\Concerns\BelongsToTenant;
use App\Tenancy\OrganizationScope;
use App\Tenancy\Tenancy;
use App\Tenancy\TenantScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One of the company's important web addresses: a name, the address, a category, how to sign
 * in and where the password is (a Vault secret or a reference in words, never a password), notes and the records it
 * belongs to. Shared by everyone in the company; an MSP's link is a client's, or every client's with no organization.
 * While working in a client, its own links and the shared ones show.
 */
class Link extends Model
{
    use Audited;
    use BelongsToTenant;
    use HasPublicId;

    public const PUBLIC_ID_PREFIX = 'lnk';

    public const CLIENT_SCOPE = 'client';

    /** Categories offered; a company can type its own. */
    public const CATEGORIES = ['Admin portals', 'Network', 'Vendors', 'Cloud', 'Monitoring', 'Other'];

    public const SIGN_IN = ['sso' => 'Single sign on', 'username' => 'Username', 'shared' => 'Shared account'];

    protected $fillable = ['name', 'url', 'category', 'sign_in', 'sign_in_note', 'username', 'secret_id', 'password_reference', 'notes'];

    protected function casts(): array
    {
        return ['archived_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        // The client being worked in: its links and the ones shared with every client.
        static::addGlobalScope(self::CLIENT_SCOPE, function (Builder $query) {
            $tenancy = app(Tenancy::class);
            if ($tenancy->initialized() && ! $tenancy->viewingAllOrganizations()) {
                $query->where(fn (Builder $q) => $q->whereNull($query->qualifyColumn('organization_id'))
                    ->orWhere($query->qualifyColumn('organization_id'), $tenancy->organization()->getKey()));
            }
        });
    }

    public function scopeActive(Builder $query): void
    {
        $query->whereNull('archived_at');
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return BelongsTo<Secret, $this> */
    public function secret(): BelongsTo
    {
        return $this->belongsTo(Secret::class)->withoutGlobalScopes([TenantScope::class, OrganizationScope::class]);
    }

    /** @return HasMany<LinkSubject, $this> */
    public function subjects(): HasMany
    {
        return $this->hasMany(LinkSubject::class);
    }

    /** @return HasMany<LinkStar, $this> */
    public function stars(): HasMany
    {
        return $this->hasMany(LinkStar::class);
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    public function isShared(): bool
    {
        return $this->organization_id === null;
    }

    public function host(): string
    {
        return (string) parse_url($this->url, PHP_URL_HOST);
    }

    /**
     * The site's own icon, fetched by the browser from the site, for a public host name only: never an address, a
     * single label or an internal suffix, so a page of links never knocks on internal devices.
     */
    public function iconUrl(): ?string
    {
        $host = mb_strtolower($this->host());
        $scheme = parse_url($this->url, PHP_URL_SCHEME);

        return $host !== '' && $scheme === 'https' && filter_var($host, FILTER_VALIDATE_IP) === false && str_contains($host, '.')
            && preg_match('/\.(local|lan|internal|home|corp|localdomain|test|example|invalid)$/', $host) !== 1
            ? 'https://'.$host.'/favicon.ico' : null;
    }

    /** How to sign in, in words: "Single sign on: Entra, blessed account", "Username jdoe". */
    public function signInLine(): ?string
    {
        return match ($this->sign_in) {
            'sso' => trim('Single sign on'.($this->sign_in_note ? ': '.$this->sign_in_note : '')),
            'username' => trim(($this->username ? 'Username '.$this->username : 'Username').($this->sign_in_note ? ' ('.$this->sign_in_note.')' : '')),
            'shared' => trim('Shared account'.($this->username ? ' '.$this->username : '').($this->sign_in_note ? ' ('.$this->sign_in_note.')' : '')),
            default => $this->sign_in_note,
        };
    }

    /** Whether its password is kept, encrypted, in the company's Vault. */
    public function passwordKeptHere(): bool
    {
        return $this->secret_id !== null;
    }

    /** Where the password is, in words, never the password. */
    public function passwordLine(): ?string
    {
        return match (true) {
            $this->secret_id !== null => 'In the Vault'.($this->secret ? ': '.$this->secret->label : ''),
            filled($this->password_reference) => $this->password_reference,
            default => null,
        };
    }
}
