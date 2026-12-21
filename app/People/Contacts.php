<?php

namespace App\People;

use App\Auth\Actor;
use App\Events\ContactDeleting;
use App\Models\Contact;
use App\Models\Organization;
use App\Writes\Authorize;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * The contacts at a client. They need organizations.manage. One contact per client is the main one. A vendor's contacts
 * are its own list, kept by Vendors. Deleting a contact announces ContactDeleting first, inside the same transaction,
 * so modules clear what points at it.
 */
final class Contacts
{
    /** @param  array<string, mixed>  $data */
    public function add(?Actor $actor, Organization $owner, array $data): Contact
    {
        $contact = new Contact;
        $contact->organization_id = $owner->getKey();

        return $this->save($actor, $contact, $data);
    }

    /** @param  array<string, mixed>  $data */
    public function save(?Actor $actor, Contact $contact, array $data): Contact
    {
        Authorize::to($actor, 'organizations.manage');

        $data = array_map(fn ($v) => is_string($v) ? (trim($v) === '' ? null : trim($v)) : $v, Arr::only($data, $contact->getFillable()));
        $sometimes = $contact->exists ? ['sometimes'] : [];
        Validator::make($data, [
            'name' => [...$sometimes, 'required', 'string', 'max:255'],
            'role' => ['nullable', 'string', 'max:120'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'mobile' => ['nullable', 'string', 'max:50'],
            'notes' => ['nullable', 'string', 'max:65535'],
            'is_primary' => ['sometimes', 'boolean'],
        ])->validate();

        DB::transaction(function () use ($contact, $data) {
            $contact->fill($data)->save();
            if ($contact->is_primary) {
                Contact::where('organization_id', $contact->organization_id)->whereKeyNot($contact->getKey())->where('is_primary', true)->get()
                    ->each(fn (Contact $other) => $other->update(['is_primary' => false]));
            }
        });

        return $contact;
    }

    public function delete(?Actor $actor, Contact $contact): void
    {
        Authorize::to($actor, 'organizations.manage');

        DB::transaction(function () use ($contact) {
            ContactDeleting::dispatch($contact);
            $contact->delete();
        });
    }
}
