<?php

namespace App\Services;

use App\Audit\Audit;
use App\Auth\Actor;
use App\Features\Feature;
use App\Models\DocPage;
use App\Models\Service;
use App\Models\User;
use App\Models\Vendor;
use App\Tenancy\OrganizationScope;
use App\Tenancy\Tenancy;
use App\Writes\Authorize;
use App\Writes\Conflict;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * The client's domains, certificates, hosting and subscriptions: add, edit, delete, record a renewal, take the checked
 * date, and who is reminded. Each needs services.manage and the plan's services, apart from asking to be reminded,
 * which anyone who can see services may do for themselves. Deleting is for the app only; the API will not offer it.
 * Linking related Documentation pages also needs docs.view and the plan's documentation.
 */
final class Services
{
    /**
     * Adds a service to the current client. A user who adds one is reminded of it.
     *
     * @param  array<string, mixed>  $data  the service's fillable fields; vendor_id an integer key in the tenant;
     *                                      doc_page_ids the related pages, integer keys in the client
     */
    public function add(?Actor $actor, array $data): Service
    {
        $this->authorize($actor);

        $fields = $this->validated(null, $data);
        $pages = $this->pages($actor, null, $data);

        return DB::transaction(function () use ($actor, $fields, $pages) {
            $service = Service::create($fields);
            if ($actor instanceof User) {
                $service->subscribers()->attach($actor->getKey());
            }
            if ($pages !== null) {
                $this->relate($service, $pages);
            }

            return $service;
        });
    }

    /** @param  array<string, mixed>  $data  the fields to change; doc_page_ids replaces its related pages */
    public function save(?Actor $actor, Service $service, array $data): Service
    {
        $this->authorize($actor);

        $fields = $this->validated($service, $data);
        $pages = $this->pages($actor, $service, $data);

        return DB::transaction(function () use ($service, $fields, $pages) {
            $service->update($fields);
            if ($pages !== null) {
                $this->relate($service, $pages);
            }

            return $service;
        });
    }

    public function delete(?Actor $actor, Service $service): void
    {
        $this->authorize($actor);

        $service->delete();
    }

    /**
     * Renewed: the expiry moves to the date given, or one term on when none is. The old one stays in the activity log.
     */
    public function renew(?Actor $actor, Service $service, mixed $expiresOn = null): Service
    {
        $this->authorize($actor);
        if ($service->status === 'cancelled') {
            throw new Conflict('A canceled service is not renewed.');
        }

        $service->update(['expires_on' => self::renewalDate($expiresOn ?? $service->nextExpiry()?->toDateString())]);

        return $service;
    }

    public function useFoundDate(?Actor $actor, Service $service): void
    {
        $this->authorize($actor);
        if (! $service->disagrees()) {
            throw new Conflict('The checked date already matches.');
        }

        $service->update(['expires_on' => $service->found_expires_on]);
    }

    /** Starts or stops reminding the person asking. Needs only services.view. */
    public function remindMe(User $actor, Service $service, bool $remind): void
    {
        Authorize::to($actor, 'services.view', Feature::Services);

        $remind ? $service->subscribers()->syncWithoutDetaching([$actor->getKey()]) : $service->subscribers()->detach($actor->getKey());
        $service->unsetRelation('subscribers');
    }

    /**
     * The people reminded before it expires, replacing those there were.
     *
     * @param  list<int>  $users  integer keys of users in the tenant
     */
    public function subscribers(?Actor $actor, Service $service, array $users): void
    {
        $this->authorize($actor);
        Validator::make(['users' => $users], [
            'users' => ['array'],
            'users.*' => ['integer', fn (string $attribute, mixed $value, \Closure $fail) => User::whereKey($value)->exists() || $fail('Pick one of the listed people.')],
        ])->validate();

        $service->subscribers()->sync($users);
        $service->unsetRelation('subscribers');
    }

    /** Whether $actor sees a service's related pages: docs.view and the plan's documentation. */
    public static function seesDocs(?Actor $actor): bool
    {
        return $actor !== null && $actor->can('docs.view') && app(Tenancy::class)->tenant()->hasFeature(Feature::Documentation);
    }

    /** A renewal date, validated: required and after today. Licenses share it. */
    public static function renewalDate(mixed $expiresOn): string
    {
        return Validator::make(['expires_on' => $expiresOn], ['expires_on' => ['required', 'date', 'after:today']], [], ['expires_on' => 'now expires'])
            ->validate()['expires_on'];
    }

    /**
     * The related pages a write names, checked to be pages of the service's client; null when it names none, so the
     * service keeps its own.
     *
     * @param  array<string, mixed>  $data
     * @return list<int>|null
     */
    private function pages(?Actor $actor, ?Service $service, array $data): ?array
    {
        if (! array_key_exists('doc_page_ids', $data)) {
            return null;
        }
        Authorize::to($actor, 'docs.view', Feature::Documentation);

        $ids = array_values(array_unique(array_map('intval', array_filter((array) $data['doc_page_ids'], filled(...)))));
        $organizationId = $service?->organization_id ?? app(Tenancy::class)->organization()->getKey();
        Validator::make(['doc_page_ids' => $ids], [
            'doc_page_ids.*' => [fn (string $attribute, mixed $value, \Closure $fail) => DocPage::query()->withoutGlobalScope(OrganizationScope::class)
                ->where('organization_id', $organizationId)->whereKey($value)->exists() || $fail('Pick one of the listed documentation pages.')],
        ])->validate();

        return $ids;
    }

    /**
     * Replaces the service's related pages, logging the pages linked and those unlinked by title.
     *
     * @param  list<int>  $pageIds
     */
    private function relate(Service $service, array $pageIds): void
    {
        $changes = $service->relatedDocs()->sync($pageIds);
        foreach (['attached' => 'docs_linked', 'detached' => 'docs_unlinked'] as $change => $event) {
            if ($changes[$change] !== []) {
                Audit::record('service', $event, $service, ['pages' => DocPage::query()->withoutGlobalScope(OrganizationScope::class)
                    ->whereKey($changes[$change])->orderBy('title')->pluck('title')->all()]);
            }
        }
        $service->unsetRelation('relatedDocs');
    }

    private function authorize(?Actor $actor): void
    {
        Authorize::to($actor, 'services.manage', Feature::Services);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function validated(?Service $service, array $data): array
    {
        $data = ServiceForm::clean(Arr::only($data, (new Service)->getFillable()));
        $sometimes = $service === null ? [] : ['sometimes'];
        $kind = $data['kind'] ?? $service?->kind;
        Validator::make($data, [
            'name' => [...$sometimes, 'required', 'string', 'max:255'],
            'kind' => [...$sometimes, 'required', Rule::in(array_keys(Service::KINDS))],
            'status' => ['sometimes', 'required', Rule::in(array_keys(Service::STATUSES))],
            'dns_host' => ['nullable', 'string', 'max:255'],
            'hostnames' => ['nullable', 'string', 'max:65535'],
            'vendor_id' => ['nullable', 'integer', fn (string $attribute, mixed $value, \Closure $fail) => Vendor::whereKey($value)->exists() || $fail('Pick one of the listed vendors.')],
            'account_number' => ['nullable', 'string', 'max:100'],
            'provider_id' => ['nullable', 'string', 'max:255'],
            'reference' => ['nullable', 'string', 'max:100'],
            'portal_url' => ['nullable', 'url', 'max:255'],
            'cost' => ['nullable', 'numeric', 'min:0'],
            'term' => ['nullable', Rule::in(array_keys(Service::TERMS))],
            'quantity' => ['nullable', 'integer', 'min:1'],
            'purchased_on' => ['nullable', 'date'],
            'expires_on' => ['nullable', 'date'],
            'auto_renew' => ['sometimes', 'boolean'],
            'internal' => ['sometimes', 'boolean', fn (string $attribute, mixed $value, \Closure $fail) => ! $value || $kind === 'certificate'
                || $fail('Only a certificate comes from an internal certificate authority.')],
            'notes' => ['nullable', 'string', 'max:65535'],
        ], [], ['vendor_id' => 'vendor', 'dns_host' => 'DNS hosted at', 'provider_id' => 'their service ID', 'portal_url' => 'managed at',
            'purchased_on' => 'purchased', 'expires_on' => 'expires', 'auto_renew' => 'renews automatically'])->validate();

        // Only a certificate is internal, and an internal one has no vendor.
        if ($kind !== 'certificate' && ($service?->internal || array_key_exists('internal', $data))) {
            $data['internal'] = false;
        }
        if ($data['internal'] ?? $service?->internal) {
            $data['vendor_id'] = null;
        }

        return $data;
    }
}
