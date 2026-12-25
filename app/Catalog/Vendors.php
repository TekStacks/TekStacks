<?php

namespace App\Catalog;

use App\Auth\Actor;
use App\Models\Vendor;
use App\Models\VendorContact;
use App\Writes\Authorize;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Vendors, shared by every client of the company, with their contacts and custom field values. Each needs
 * catalog.manage.
 */
final class Vendors
{
    public const MAX_CONTACTS = 50;

    public const MAX_ENTRIES = 10;

    /**
     * Adds or changes a vendor. Only the fields given change. `contacts`, when given, is the whole list: an entry with
     * the `id` of one of this vendor's contacts changes it, one without adds a contact, and contacts left out are
     * removed.
     *
     * @param  array<string, mixed>  $data  the vendor's fillable fields, and contacts: a list of {id?, type, label?, name?,
     *                                      phones?: list<{label?, number}>, emails?: list<{label?, address}>, notes?}
     */
    public function save(?Actor $actor, ?Vendor $vendor, array $data): Vendor
    {
        Authorize::to($actor, 'catalog.manage');

        $contacts = array_key_exists('contacts', $data) ? $this->cleanContacts($data['contacts']) : null;
        $data = Arr::only($data, (new Vendor)->getFillable());
        if (array_key_exists('name', $data)) {
            $data['name'] = trim((string) $data['name']);
        }
        if (array_key_exists('custom', $data)) {
            CustomValues::assertKnown('vendor', $data['custom']);
            $data['custom'] = CustomValues::merge($vendor?->custom, $data['custom']);
        }
        $ownIds = $vendor?->contacts()->pluck('public_id')->all() ?? [];

        Validator::make([...$data, ...($contacts === null ? [] : ['contacts' => $contacts])], [
            'name' => [...($vendor === null ? [] : ['sometimes']), 'required', 'string', 'max:120',
                fn (string $attribute, mixed $value, \Closure $fail) => ! Vendor::where('name', $value)->whereKeyNot($vendor?->getKey() ?? 0)->exists()
                    || $fail('There is already a vendor with that name.')],
            'provides' => ['nullable', 'string', 'max:255'],
            'account_number' => ['nullable', 'string', 'max:100'],
            'website' => ['nullable', 'url', 'max:255'],
            'address' => ['nullable', 'string', 'max:65535'],
            'notes' => ['nullable', 'string', 'max:65535'],
            'custom' => ['nullable', 'array'],
            ...CustomValues::rules(array_key_exists('custom', $data) ? CustomValues::fields('vendor') : []),
            'contacts' => ['sometimes', 'array', 'max:'.self::MAX_CONTACTS],
            'contacts.*.id' => ['nullable', 'string', 'distinct', Rule::in($ownIds)],
            'contacts.*.type' => ['required', Rule::in(array_keys(VendorContact::TYPES))],
            'contacts.*.label' => ['nullable', 'required_if:contacts.*.type,other', 'string', 'max:60'],
            'contacts.*.name' => ['nullable', 'string', 'max:255'],
            'contacts.*.phones' => ['array', 'max:'.self::MAX_ENTRIES],
            'contacts.*.phones.*.label' => ['nullable', 'string', 'max:30'],
            'contacts.*.phones.*.number' => ['required', 'string', 'max:50'],
            'contacts.*.emails' => ['array', 'max:'.self::MAX_ENTRIES],
            'contacts.*.emails.*.label' => ['nullable', 'string', 'max:30'],
            'contacts.*.emails.*.address' => ['required', 'email', 'max:255'],
            'contacts.*.notes' => ['nullable', 'string', 'max:65535'],
        ], [
            'contacts.*.id.in' => 'That contact is not one of this vendor\'s.',
            'contacts.*.label.required_if' => 'Say what this contact is.',
        ], ['contacts.*.type' => 'type', 'contacts.*.label' => 'label', 'contacts.*.phones.*.number' => 'number', 'contacts.*.emails.*.address' => 'email address'])->validate();

        return DB::transaction(function () use ($vendor, $data, $contacts) {
            if ($vendor !== null) {
                $vendor->update($data);
            } else {
                $vendor = Vendor::create($data);
            }
            if ($contacts !== null) {
                $this->syncContacts($vendor, $contacts);
            }

            return $vendor;
        });
    }

    public function archive(?Actor $actor, Vendor $vendor, bool $archived = true): void
    {
        Authorize::to($actor, 'catalog.manage');

        $vendor->forceFill(['archived_at' => $archived ? now() : null])->save();
    }

    /** Removes a vendor, for an import undone before anything used it. */
    public function delete(?Actor $actor, Vendor $vendor): void
    {
        Authorize::to($actor, 'catalog.manage');

        $vendor->delete();
    }

    /**
     * Text trimmed and empty text null; phone and email entries with nothing in them dropped, as a form's empty row is.
     * A form's lists are keyed by row; they are taken in order. Anything else is passed on for the rules to refuse.
     *
     * @return list<array<string, mixed>>|mixed
     */
    private function cleanContacts(mixed $contacts): mixed
    {
        if (! is_array($contacts)) {
            return $contacts;
        }
        $contacts = array_values($contacts);
        $text = fn ($v) => is_string($v) ? (trim($v) === '' ? null : trim($v)) : $v;

        return array_map(function ($contact) use ($text) {
            if (! is_array($contact)) {
                return $contact;
            }
            $contact = array_map($text, Arr::only($contact, ['id', 'type', 'label', 'name', 'phones', 'emails', 'notes']));
            foreach (['phones' => 'number', 'emails' => 'address'] as $list => $value) {
                $entries = $contact[$list] ?? [];
                $contact[$list] = is_array($entries) ? array_values(array_filter(array_map(
                    fn ($entry) => is_array($entry) ? array_map($text, Arr::only($entry, ['label', $value])) : $entry,
                    $entries,
                ), fn ($entry) => ! is_array($entry) || filled($entry[$value] ?? null) || filled($entry['label'] ?? null))) : $entries;
            }
            if (($contact['type'] ?? null) !== 'other') {
                $contact['label'] = null;
            }

            return $contact;
        }, $contacts);
    }

    /** @param  list<array<string, mixed>>  $contacts */
    private function syncContacts(Vendor $vendor, array $contacts): void
    {
        $existing = $vendor->contacts()->get()->keyBy('public_id');
        $kept = [];
        foreach ($contacts as $sort => $row) {
            $fields = [
                'type' => $row['type'], 'label' => $row['label'] ?? null, 'name' => $row['name'] ?? null, 'notes' => $row['notes'] ?? null, 'sort' => $sort,
                'phones' => array_map(fn (array $p) => ['label' => $p['label'] ?? null, 'number' => $p['number']], $row['phones'] ?? []) ?: null,
                'emails' => array_map(fn (array $e) => ['label' => $e['label'] ?? null, 'address' => strtolower($e['address'])], $row['emails'] ?? []) ?: null,
            ];
            $contact = isset($row['id']) ? $existing->get($row['id']) : null;
            if ($contact !== null) {
                $contact->update($fields);
            } else {
                $contact = $vendor->contacts()->make($fields);
                $contact->save();
            }
            $kept[] = $contact->public_id;
        }
        $existing->reject(fn (VendorContact $c) => in_array($c->public_id, $kept, true))->each->delete();
    }
}
