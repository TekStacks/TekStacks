<?php

namespace App\Links;

use App\Auth\Actor;
use App\Models\Asset;
use App\Models\Link;
use App\Models\LinkStar;
use App\Models\LinkSubject;
use App\Models\Location;
use App\Models\Secret;
use App\Models\Service;
use App\Models\User;
use App\Models\Vendor;
use App\Tenancy\OrganizationScope;
use App\Tenancy\Tenancy;
use App\Vault\Vault;
use App\Writes\Authorize;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The company's links: add, edit, archive, the records each belongs to, and each person's stars. On every plan. Adding,
 * editing and archiving need links.manage; anyone signed in stars the links they see. A password is never stored here:
 * it is a Vault secret, picked, or a reference in words.
 */
final class Links
{
    /**
     * The records a link can belong to, by the kind the API and assistants name. @var array<string,
     * class-string<Model>>
     */
    public const SUBJECTS = ['equipment' => Asset::class, 'location' => Location::class, 'vendor' => Vendor::class, 'service' => Service::class];

    /**
     * @param  array<string, mixed>  $data  the fillable fields (secret_id an integer key), every_client (true to share
     *                                      it with every client of an MSP), subjects (a list of models it belongs to)
     */
    public function add(?Actor $actor, array $data): Link
    {
        Authorize::to($actor, 'links.manage');
        $tenancy = app(Tenancy::class);
        $shared = (bool) ($data['every_client'] ?? false) && $tenancy->tenant()->managesClients();
        if (! $shared && $tenancy->viewingAllOrganizations()) {
            throw ValidationException::withMessages(['every_client' => 'Choose a client, or share the link with every client.']);
        }
        $organizationId = $shared ? null : $tenancy->organization()->getKey();
        $fields = $this->validated(null, $organizationId, $data);

        return DB::transaction(function () use ($fields, $organizationId, $data) {
            $link = new Link($fields);
            $link->organization_id = $organizationId;
            $link->save();
            $this->attach($link, $data);

            return $link;
        });
    }

    /** @param  array<string, mixed>  $data  the fields to change; subjects given replace the ones it has */
    public function save(?Actor $actor, Link $link, array $data): Link
    {
        Authorize::to($actor, 'links.manage');
        $organizationId = $link->organization_id;
        if (array_key_exists('every_client', $data) && app(Tenancy::class)->tenant()->managesClients()) {
            $organizationId = $data['every_client'] ? null : ($link->organization_id ?? (app(Tenancy::class)->viewingAllOrganizations()
                ? throw ValidationException::withMessages(['every_client' => 'Choose the client it is for first.'])
                : app(Tenancy::class)->organization()->getKey()));
        }
        $fields = $this->validated($link, $organizationId, $data);

        return DB::transaction(function () use ($link, $fields, $organizationId, $data) {
            $link->fill($fields);
            $link->organization_id = $organizationId;
            $link->save();
            $this->attach($link, $data);

            return $link;
        });
    }

    public function archive(?Actor $actor, Link $link, bool $archived = true): Link
    {
        Authorize::to($actor, 'links.manage');
        $link->forceFill(['archived_at' => $archived ? ($link->archived_at ?? now()) : null])->save();

        return $link;
    }

    /** Removes a link and the stars on it, for an import undone before anything used it. */
    public function delete(?Actor $actor, Link $link): void
    {
        Authorize::to($actor, 'links.manage');

        $link->delete();
    }

    /** A person's own star on a link they can see, for their dashboard. */
    public function star(User $user, Link $link, bool $starred = true): void
    {
        $star = LinkStar::where('link_id', $link->getKey())->where('user_id', $user->getKey())->first();
        if ($starred && $star === null) {
            LinkStar::create(['link_id' => $link->getKey(), 'user_id' => $user->getKey()]);
        } elseif (! $starred && $star !== null) {
            $star->delete();
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function validated(?Link $link, ?int $organizationId, array $data): array
    {
        $fields = array_map(fn ($v) => is_string($v) ? (trim($v) === '' ? null : trim($v)) : $v, Arr::only($data, (new Link)->getFillable()));
        $after = [...($link?->only($link->getFillable()) ?? []), ...$fields];
        $tenant = app(Tenancy::class)->tenant();

        Validator::make([...$after, 'subjects' => $data['subjects'] ?? []], [
            'name' => ['required', 'string', 'max:120'],
            'url' => ['required', 'string', 'max:2048', 'url:http,https'],
            'category' => ['nullable', 'string', 'max:60'],
            'sign_in' => ['nullable', Rule::in(array_keys(Link::SIGN_IN))],
            'sign_in_note' => ['nullable', 'string', 'max:255'],
            'username' => ['nullable', 'string', 'max:255'],
            'secret_id' => ['nullable', 'integer', 'prohibits:password_reference', function (string $attribute, mixed $value, \Closure $fail) use ($tenant, $organizationId) {
                $secret = Secret::withoutGlobalScope(OrganizationScope::class)->find($value);
                match (true) {
                    ! Vault::on($tenant) => $fail('The Vault is not on for this company. Say where the password is in words instead.'),
                    $secret === null => $fail('Pick one of the listed secrets.'),
                    $organizationId !== null && (int) $secret->organization_id !== $organizationId => $fail('Pick a secret of the link\'s own client.'),
                    default => null,
                };
            }],
            'password_reference' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:65535'],
            'subjects' => ['array', 'max:50'],
            'subjects.*' => [function (string $attribute, mixed $value, \Closure $fail) use ($organizationId) {
                if (! $value instanceof Model || ! in_array($value::class, self::SUBJECTS, true)) {
                    $fail('A link belongs to equipment, a location, a vendor or a service.');
                } elseif ($organizationId !== null && $value->getAttribute('organization_id') !== null && (int) $value->getAttribute('organization_id') !== $organizationId) {
                    $fail('Pick records of the link\'s own client.');
                }
            }],
        ], ['secret_id.prohibits' => 'The password is in the Vault or somewhere you name, not both.'],
            ['secret_id' => 'Vault secret', 'password_reference' => 'where the password is', 'sign_in' => 'how to sign in', 'sign_in_note' => 'sign in note', 'url' => 'address'])->validate();

        return $fields;
    }

    /** The records it belongs to, when given: the list replaces the one it had (of the kinds given, when named). */
    private function attach(Link $link, array $data): void
    {
        if (! array_key_exists('subjects', $data)) {
            return;
        }
        $wanted = collect($data['subjects'] ?? [])->map(fn (Model $m) => $m->getMorphClass().':'.$m->getKey())->unique();
        // A form that offers only some kinds (services without the plan's Services) leaves the others as they are.
        $kinds = $data['subject_kinds'] ?? null;
        $link->subjects()->get()->each(function (LinkSubject $s) use ($wanted, $kinds) {
            if (($kinds === null || in_array($s->subject_type, $kinds, true)) && ! $wanted->contains($s->subject_type.':'.$s->subject_id)) {
                $s->delete();
            }
        });
        foreach ($wanted as $key) {
            [$type, $id] = explode(':', $key);
            LinkSubject::firstOrCreate(['link_id' => $link->getKey(), 'subject_type' => $type, 'subject_id' => (int) $id]);
        }
    }

    /** What a record a link belongs to is called. */
    public static function subjectName(Model $record): string
    {
        return $record instanceof Asset ? $record->networkName() : (string) ($record->getAttribute('name') ?? $record->getAttribute('public_id'));
    }

    /** The kind of a record a link belongs to, as the API names it. */
    public static function subjectKind(Model $record): ?string
    {
        return array_search($record::class, self::SUBJECTS, true) ?: null;
    }

    /** @return Collection<int, Link> The active links that belong to a record, for its page. */
    public static function on(Model $record)
    {
        return Link::active()->whereHas('subjects', fn ($q) => $q->where('subject_type', $record->getMorphClass())->where('subject_id', $record->getKey()))
            ->orderBy('name')->get();
    }
}
