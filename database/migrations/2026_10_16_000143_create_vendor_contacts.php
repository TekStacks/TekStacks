<?php

use App\Support\PublicId;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Vendor contacts become a list: any number per vendor, each with a type (Account rep, Support, Billing, Sales, After
 * hours, or Other with its own label), an optional name, labeled phone numbers and email addresses, and notes.
 *
 * Nothing is lost on the way in. A vendor's own contact fields become an Other contact labeled Contact; its support
 * phone, email and site become a Support contact, the site in its notes. The people already recorded at a vendor
 * (contacts with a vendor_id) move too, their role deciding the type where it names one and otherwise becoming an
 * Other label; the main contact goes first. The vendor columns are then dropped, and the moved people rows deleted.
 */
return new class extends Migration
{
    private const TYPES = ['account_rep' => 'Account rep', 'support' => 'Support', 'billing' => 'Billing', 'sales' => 'Sales', 'after_hours' => 'After hours'];

    public function up(): void
    {
        Schema::create('vendor_contacts', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 14)->charset('ascii')->collation('ascii_bin')->unique();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('vendor_id')->constrained()->cascadeOnDelete();
            $table->string('type', 12); // account_rep | support | billing | sales | after_hours | other
            $table->string('label', 60)->nullable(); // what an Other contact is
            $table->string('name')->nullable();
            $table->json('phones')->nullable(); // [{label, number}]
            $table->json('emails')->nullable(); // [{label, address}]
            $table->text('notes')->nullable();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
            $table->index(['tenant_id', 'vendor_id']);
        });

        $now = now();
        foreach (DB::table('vendors')->orderBy('id')->get() as $vendor) {
            $people = DB::table('contacts')->where('vendor_id', $vendor->id)->orderByDesc('is_primary')->orderBy('name')->get();
            foreach ($this->contactsFor($vendor, $people) as $sort => $row) {
                DB::table('vendor_contacts')->insert([
                    'public_id' => PublicId::generate('vct'), 'tenant_id' => $vendor->tenant_id, 'vendor_id' => $vendor->id,
                    'type' => $row['type'], 'label' => $row['label'], 'name' => filled($row['name']) ? mb_substr(trim($row['name']), 0, 255) : null,
                    'phones' => $row['phones'] === [] ? null : json_encode($row['phones']), 'emails' => $row['emails'] === [] ? null : json_encode($row['emails']),
                    'notes' => $row['notes'], 'sort' => $sort, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }

        DB::table('contacts')->whereNotNull('vendor_id')->delete();

        Schema::table('vendors', function (Blueprint $table) {
            $table->dropColumn(['contact_name', 'contact_email', 'contact_phone', 'support_phone', 'support_email', 'support_url']);
        });
    }

    /**
     * The contacts one vendor's row and the people at it become, in order. Public so the move can be checked without
     * running the schema change.
     *
     * @param  iterable<object>  $people  contacts rows with this vendor_id, the main one first
     * @return list<array{
     *     type: string,
     *     label: ?string,
     *     name: ?string,
     *     phones: list<array{label: string, number: string}>,
     *     emails: list<array{label: string, address: string}>,
     *     notes: ?string,
     * }>
     */
    public function contactsFor(object $vendor, iterable $people): array
    {
        $rows = [];
        foreach ($people as $person) {
            [$type, $label] = $this->typeFor((string) $person->role);
            $rows[] = [
                'type' => $type, 'label' => $label, 'name' => $person->name,
                'phones' => array_values(array_filter([
                    filled($person->phone) ? ['label' => 'Main', 'number' => $person->phone] : null,
                    filled($person->mobile) ? ['label' => 'Mobile', 'number' => $person->mobile] : null,
                ])),
                'emails' => filled($person->email) ? [['label' => 'Main', 'address' => $person->email]] : [],
                'notes' => $this->notes([$this->saysMore($type, (string) $person->role) ? 'Role: '.trim($person->role) : null, $person->notes]),
            ];
        }

        // The vendor's own contact, unless the same person is already on the list.
        if (filled($vendor->contact_name ?? null) || filled($vendor->contact_email ?? null) || filled($vendor->contact_phone ?? null)) {
            $same = collect(array_keys($rows))->first(fn (int $i) => filled($vendor->contact_name) && strcasecmp(trim((string) $rows[$i]['name']), trim($vendor->contact_name)) === 0);
            if ($same === null) {
                $rows[] = ['type' => 'other', 'label' => 'Contact', 'name' => $vendor->contact_name, 'phones' => [], 'emails' => [], 'notes' => null];
                $same = array_key_last($rows);
            }
            $this->addPhone($rows[$same], $vendor->contact_phone);
            $this->addEmail($rows[$same], $vendor->contact_email);
        }

        // Support: joined to a Support contact already holding that number, or a new one.
        if (filled($vendor->support_phone ?? null) || filled($vendor->support_email ?? null) || filled($vendor->support_url ?? null)) {
            $digits = fn (?string $phone) => preg_replace('/\D/', '', (string) $phone);
            $same = collect(array_keys($rows))->first(fn (int $i) => $rows[$i]['type'] === 'support'
                && (blank($vendor->support_phone) || collect($rows[$i]['phones'])->contains(fn (array $p) => $digits($p['number']) === $digits($vendor->support_phone))));
            if ($same === null) {
                $rows[] = ['type' => 'support', 'label' => null, 'name' => null, 'phones' => [], 'emails' => [], 'notes' => null];
                $same = array_key_last($rows);
            }
            $this->addPhone($rows[$same], $vendor->support_phone);
            $this->addEmail($rows[$same], $vendor->support_email);
            if (filled($vendor->support_url)) {
                $rows[$same]['notes'] = $this->notes([$rows[$same]['notes'], 'Support site: '.$vendor->support_url]);
            }
        }

        return $rows;
    }

    public function down(): void
    {
        Schema::table('vendors', function (Blueprint $table) {
            $table->string('contact_name')->nullable()->after('website');
            $table->string('contact_email')->nullable()->after('contact_name');
            $table->string('contact_phone', 50)->nullable()->after('contact_email');
            $table->string('support_phone', 50)->nullable()->after('contact_phone');
            $table->string('support_email')->nullable()->after('support_phone');
            $table->string('support_url')->nullable()->after('support_email');
        });

        foreach (DB::table('vendor_contacts')->orderBy('sort')->get()->groupBy('vendor_id') as $vendorId => $contacts) {
            $first = fn (?string $json, string $key) => json_decode((string) $json, true)[0][$key] ?? null;
            $contact = $contacts->firstWhere('type', '!=', 'support');
            $support = $contacts->firstWhere('type', 'support');
            preg_match('/Support site: (\S+)/', (string) $support?->notes, $site);
            DB::table('vendors')->where('id', $vendorId)->update([
                'contact_name' => $contact?->name, 'contact_email' => $first($contact?->emails, 'address'), 'contact_phone' => $first($contact?->phones, 'number'),
                'support_phone' => $first($support?->phones, 'number'), 'support_email' => $first($support?->emails, 'address'), 'support_url' => $site[1] ?? null,
            ]);
        }

        Schema::dropIfExists('vendor_contacts');
    }

    /** @return array{0: string, 1: ?string} */
    private function typeFor(string $role): array
    {
        $role = trim($role);
        $type = match (true) {
            (bool) preg_match('/after.?hours|emergency|on.?call/i', $role) => 'after_hours',
            (bool) preg_match('/billing|invoice|accounts? (payable|receivable)|finance/i', $role) => 'billing',
            (bool) preg_match('/support|help ?desk|technical|service desk/i', $role) => 'support',
            (bool) preg_match('/sales/i', $role) => 'sales',
            (bool) preg_match('/account|rep\b|representative/i', $role) => 'account_rep',
            default => 'other',
        };

        return [$type, $type === 'other' ? mb_substr($role !== '' ? $role : 'Contact', 0, 60) : null];
    }

    private function saysMore(string $type, string $role): bool
    {
        $role = trim($role);

        return $type !== 'other' && $role !== '' && strcasecmp($role, self::TYPES[$type]) !== 0
            && ! ($type === 'account_rep' && preg_match('/^account (manager|rep|representative|executive)$/i', $role));
    }

    /** @param  list<?string>  $parts */
    private function notes(array $parts): ?string
    {
        $parts = array_values(array_filter(array_map(fn (?string $p) => $p === null ? null : trim($p), $parts), filled(...)));

        return $parts === [] ? null : implode("\n", $parts);
    }

    private function addPhone(array &$row, ?string $number): void
    {
        $digits = fn (?string $phone) => preg_replace('/\D/', '', (string) $phone);
        if (filled($number) && ! collect($row['phones'])->contains(fn (array $p) => $digits($p['number']) === $digits($number))) {
            $row['phones'][] = ['label' => 'Main', 'number' => trim($number)];
        }
    }

    private function addEmail(array &$row, ?string $address): void
    {
        if (filled($address) && ! collect($row['emails'])->contains(fn (array $e) => strcasecmp($e['address'], trim($address)) === 0)) {
            $row['emails'][] = ['label' => 'Main', 'address' => trim($address)];
        }
    }
};
