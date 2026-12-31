<?php

namespace App\Audit;

use App\Auth\PlatformStaff;
use App\Http\Middleware\AssignRequestId;
use App\Models\ApiToken;
use App\Models\Concerns\HasPublicId;
use App\Models\Organization;
use App\Models\Tenant;
use App\Tenancy\Tenancy;
use App\Tenancy\TenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Context;
use LogicException;
use Spatie\Activitylog\Models\Activity as SpatieActivity;

/**
 * One audit log entry. Append only: nothing in the application can change or
 * remove one. Reads are limited to the current tenant like any tenant data;
 * platform events (tenant_id null) are read by removing TenantScope by name.
 */
class Activity extends SpatieActivity
{
    use HasPublicId;

    public const PUBLIC_ID_PREFIX = 'act';

    protected static function booted(): void
    {
        static::addGlobalScope(new TenantScope);

        static::creating(fn (Activity $activity) => $activity->fillContext());

        static::updating(fn () => throw new LogicException('The activity log is append only.'));
        static::deleting(fn () => throw new LogicException('The activity log is append only.'));
    }

    /**
     * Fills the tenant, client, actor and request from the subject and the moment, leaving what is already set. An
     * entry a source writes on its own names no causer.
     */
    public function fillContext(?Model $subject = null): void
    {
        $subject ??= $this->subject;

        $this->tenant_id ??= self::tenantIdOf($subject) ?? self::currentTenantId();
        $this->organization_id ??= $subject instanceof Organization ? $subject->getKey() : $subject?->getAttribute('organization_id');
        $this->actor_type ??= app(AuditContext::class)->actorType() ?? self::actorTypeFor($this);
        $this->actor_via ??= app(AuditContext::class)->via();
        // A source applying on its own has no person behind it, even when someone signed in started its sync.
        if ($this->actor_type === 'source') {
            $this->causer_type = null;
            $this->causer_id = null;
        }

        $this->request_id ??= Context::get('request_id');

        if (self::inRequest()) {
            $this->ip ??= request()->ip();
            $this->user_agent ??= substr((string) request()->userAgent(), 0, 512) ?: null;
        }
    }

    /** The kind of record the entry is about, null when TekStacks no longer has that kind, so the entry has no subject to load. */
    public function getSubjectTypeAttribute(?string $type): ?string
    {
        return $type !== null && class_exists(Relation::getMorphedModel($type) ?? $type) ? $type : null;
    }

    /** Who did it, as the activity log says it: "Dana Lee via Claude" for a person through their assistant. */
    public function actorLabel(): string
    {
        $who = $this->causer instanceof ApiToken ? $this->causer->label() : ($this->causer?->name ?? ucfirst((string) $this->actor_type));

        return $this->actor_via !== null ? "{$who} via {$this->actor_via}" : $who;
    }

    private static function tenantIdOf(?Model $subject): ?int
    {
        return match (true) {
            $subject instanceof Tenant => $subject->getKey(),
            $subject !== null => $subject->getAttribute('tenant_id'),
            default => null,
        };
    }

    private static function currentTenantId(): ?int
    {
        $tenancy = app(Tenancy::class);

        return $tenancy->initialized() ? $tenancy->tenant()->getKey() : null;
    }

    /** Whether this runs in an HTTP request, rather than a queued job or a command. */
    private static function inRequest(): bool
    {
        return app()->bound('request') && request()->attributes->has(AssignRequestId::ATTRIBUTE);
    }

    /**
     * A signed in person is a user. Inside a request with nobody signed in
     * (sign up, a failed sign in) it is a guest. Anything else, a queued job
     * or a command, is the system, even when it carries the id of the request
     * that queued it.
     */
    private static function actorTypeFor(Activity $activity): string
    {
        return match (true) {
            $activity->causer_type !== null && is_a(Relation::getMorphedModel($activity->causer_type) ?? $activity->causer_type, PlatformStaff::class, true) => 'admin',
            $activity->causer_id !== null => 'user',
            self::inRequest() => 'guest',
            default => 'system',
        };
    }
}
