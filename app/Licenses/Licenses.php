<?php

namespace App\Licenses;

use App\Audit\Audit;
use App\Auth\Actor;
use App\Features\Feature;
use App\Models\License;
use App\Models\Software;
use App\Models\User;
use App\Models\Vendor;
use App\Renewals\ReminderList;
use App\Services\Services;
use App\Writes\Authorize;
use App\Writes\Conflict;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Software and the licenses bought for it: add, edit and delete both, record a renewal, and reveal a key. Each needs
 * licenses.manage and the plan's licenses, apart from asking to be reminded, which anyone who can see licenses may do
 * for themselves. Seats are App\Licenses\Seats.
 */
final class Licenses
{
    /** @param  array<string, mixed>  $data  name, publisher, category, notes */
    public function addSoftware(?Actor $actor, array $data): Software
    {
        $this->authorize($actor);

        return Software::create($this->validatedSoftware(null, $data));
    }

    /** @param  array<string, mixed>  $data */
    public function saveSoftware(?Actor $actor, Software $software, array $data): Software
    {
        $this->authorize($actor);

        $software->update($this->validatedSoftware($software, $data));

        return $software;
    }

    /** Its licenses and seats go with it. */
    public function deleteSoftware(?Actor $actor, Software $software): void
    {
        $this->authorize($actor);

        $software->delete();
    }

    /**
     * Adds a license to a piece of software, in its client. A user who adds one is reminded of it while the reminder list for its client reaches nobody.
     *
     * @param  array<string, mixed>  $data  the license's fillable fields; vendor_id an integer key in the tenant
     */
    public function add(?Actor $actor, Software $software, array $data): License
    {
        $this->authorize($actor);

        $license = new License($this->validated(null, $data));
        $license->software()->associate($software);
        $license->organization_id = $software->organization_id;
        $license->save();
        if ($actor instanceof User && ReminderList::for($license->organization)->reachesNobody()) {
            $license->subscribers()->attach($actor->getKey());
        }

        return $license;
    }

    /**
     * Changes a license. An empty key keeps the one stored; a new one is logged as replaced, without the key.
     *
     * @param  array<string, mixed>  $data
     */
    public function save(?Actor $actor, License $license, array $data): License
    {
        $this->authorize($actor);

        $license->fill($this->validated($license, $data));
        $keyReplaced = $license->isDirty('license_key');
        $license->save();
        if ($keyReplaced) {
            Audit::record('license', 'key_replaced', $license);
        }

        return $license;
    }

    /** Its seats go with it. */
    public function delete(?Actor $actor, License $license): void
    {
        $this->authorize($actor);

        $license->delete();
    }

    /**
     * Renewed: the expiry moves to the date given, or one term on when none is. The old one stays in the activity log.
     */
    public function renew(?Actor $actor, License $license, mixed $expiresOn = null): License
    {
        $this->authorize($actor);
        if ($license->status === 'cancelled') {
            throw new Conflict('A canceled license is not renewed.');
        }

        $license->update(['expires_on' => Services::renewalDate($expiresOn ?? $license->nextExpiry()?->toDateString())]);

        return $license;
    }

    /** Starts or stops reminding the person asking. Needs only licenses.view. */
    public function remindMe(User $actor, License $license, bool $remind): void
    {
        Authorize::to($actor, 'licenses.view', Feature::Licenses);

        $changed = $remind ? $license->subscribers()->syncWithoutDetaching([$actor->getKey()])['attached'] !== [] : $license->subscribers()->detach($actor->getKey()) > 0;
        if ($changed) {
            $this->recordReminded($license);
        }
    }

    /**
     * Sets the people reminded of a license, on top of its reminder list.
     *
     * @param  list<int>  $users  user keys in the tenant
     */
    public function subscribers(?Actor $actor, License $license, array $users): void
    {
        $this->authorize($actor);
        Validator::make(['users' => $users], [
            'users' => ['array'],
            'users.*' => ['integer', fn (string $attribute, mixed $value, \Closure $fail) => User::whereKey($value)->exists() || $fail('Pick one of the listed people.')],
        ])->validate();

        $changes = $license->subscribers()->sync($users);
        if ($changes['attached'] !== [] || $changes['detached'] !== []) {
            $this->recordReminded($license);
        }
        $license->unsetRelation('subscribers');
    }

    /** Turns its reminders off, so nobody is reminded of it, or back on for its reminder list and its own people. */
    public function reminders(?Actor $actor, License $license, bool $on): void
    {
        $this->authorize($actor);

        $license->forceFill(['reminders_off' => ! $on])->save();
    }

    /** The key in full. A read, but every one is audited, so it needs licenses.manage like a write. */
    public function revealKey(?Actor $actor, License $license): ?string
    {
        $this->authorize($actor);

        Audit::record('license', 'key_revealed', $license);

        return $license->license_key;
    }

    /** Logs who is now reminded of a license, beyond its reminder list. */
    private function recordReminded(License $license): void
    {
        Audit::record('license', 'reminded_changed', $license, ['reminded' => $license->subscribers()->orderBy('users.name')->pluck('users.name')->all()]);
    }

    private function authorize(?Actor $actor): void
    {
        Authorize::to($actor, 'licenses.manage', Feature::Licenses);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function validatedSoftware(?Software $software, array $data): array
    {
        $data = LicenseForm::clean(Arr::only($data, (new Software)->getFillable()));
        Validator::make($data, [
            'name' => [...($software === null ? [] : ['sometimes']), 'required', 'string', 'max:255'],
            'publisher' => ['nullable', 'string', 'max:120'],
            'category' => ['sometimes', 'required', Rule::in(array_keys(Software::CATEGORIES))],
            'notes' => ['nullable', 'string', 'max:65535'],
        ])->validate();

        return $data;
    }

    /**
     * The form's rules, then LicenseForm::clean: a site license has no seat count, a perpetual one no expiry, and an
     * empty key on an edit keeps the old one. On an edit only the fields given are checked.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function validated(?License $license, array $data): array
    {
        $data = LicenseForm::clean(Arr::only($data, (new License)->getFillable()), editing: $license !== null);
        $sometimes = $license === null ? [] : ['sometimes'];
        Validator::make($data, [
            'name' => ['nullable', 'string', 'max:255'],
            'status' => ['sometimes', 'required', Rule::in(array_keys(License::STATUSES))],
            'kind' => [...$sometimes, 'required', Rule::in(array_keys(License::KINDS))],
            'seats' => ['nullable', 'integer', 'min:1'],
            'vendor_id' => ['nullable', 'integer', fn (string $attribute, mixed $value, \Closure $fail) => Vendor::whereKey($value)->exists() || $fail('Pick one of the listed vendors.')],
            'order_number' => ['nullable', 'string', 'max:100'],
            'purchased_on' => ['nullable', 'date'],
            'term' => ['nullable', Rule::in(array_keys(License::TERMS))],
            'expires_on' => ['nullable', 'date'],
            'auto_renew' => ['sometimes', 'boolean'],
            'cost' => ['nullable', 'numeric', 'min:0'],
            'license_key' => ['nullable', 'string', 'max:5000'],
            'notes' => ['nullable', 'string', 'max:65535'],
        ], [], ['vendor_id' => 'bought from', 'order_number' => 'order number', 'purchased_on' => 'purchased', 'expires_on' => 'expires or renews',
            'auto_renew' => 'renews automatically', 'license_key' => 'key or account', 'kind' => 'seats go to'])->validate();

        // An edit that leaves the kind or term out still follows the one stored.
        $given = fn (string $key) => array_key_exists($key, $data) ? $data[$key] : $license?->{$key};
        if ($given('kind') === 'site') {
            $data['seats'] = null;
        }
        if ($given('term') === 'perpetual') {
            $data['expires_on'] = null;
            $data['auto_renew'] = false;
        }

        return $data;
    }
}
