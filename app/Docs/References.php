<?php

namespace App\Docs;

use App\Features\Feature;
use App\Models\Asset;
use App\Models\Change;
use App\Models\DocPage;
use App\Models\Employee;
use App\Models\File;
use App\Models\Location;
use App\Models\VirtualMachine;
use App\Tenancy\Tenancy;
use Closure;
use Illuminate\Database\Eloquent\Collection;

/**
 * Typed references in a page: [[IT-00042]], [[Jane Doe]], [[West Branch]], [[FS-02]] or [[Firewall]] become links to
 * that equipment (by tag), person, location, virtual machine (by name), page or file. Checked in that order: a page
 * title, a file name, an equipment tag, a location, a virtual machine, then a person. Code blocks and inline code are
 * left alone, since Mermaid uses [[ ]] for a shape. Anything not found stays as plain text. On a client's page a page of
 * the company's own comes last, after every record of the client's; a company page read in a client links to the
 * company's pages alone.
 */
class References
{
    private const PATTERN = '/\[\[([^\[\]\n]{1,120})\]\]/';

    /**
     * @param  (callable(string): ?string)|null  $resolver  the address for a name, or null for plain text; References' own
     *                                                      lookup when not given
     */
    public static function link(string $markdown, ?callable $resolver = null): string
    {
        $resolver ??= self::urlFor(...);
        // Split out fenced blocks and inline code; only the text between them is touched.
        $parts = preg_split('/(```.*?```|`[^`\n]*`)/s', $markdown, -1, PREG_SPLIT_DELIM_CAPTURE);

        return collect($parts)->map(fn (string $part, int $i) => $i % 2 === 1 ? $part : preg_replace_callback(self::PATTERN, function (array $m) use ($resolver) {
            $name = trim($m[1]);
            $url = $resolver($name);

            return $url ? '['.str_replace(['[', ']'], ['\[', '\]'], $name).']('.$url.')' : $name;
        }, $part))->join('');
    }

    /**
     * The text of every reference in a body, for "documented in" lists.
     *
     * @return list<string>
     */
    public static function names(?string $markdown): array
    {
        preg_match_all(self::PATTERN, (string) $markdown, $m);

        return array_values(array_unique(array_map('trim', $m[1])));
    }

    /**
     * The resolver for the references in $page, or null for the usual lookup. The records around a company page read in a
     * client are the client's, so its references resolve to the company's own pages or stay plain text.
     *
     * @return (Closure(string): ?string)|null
     */
    public static function resolverFor(DocPage $page): ?Closure
    {
        $owner = $page->readFrom();
        if ($owner === null) {
            return null;
        }

        return function (string $name) use ($owner): ?string {
            $found = DocPage::active()->where('organization_id', $owner->getKey())->where('title', $name)->first();

            return $found === null ? null : route('docs.show', $found);
        };
    }

    private static function urlFor(string $name): ?string
    {
        return match (true) {
            ($record = self::resolve($name)) === null => null,
            $record instanceof DocPage => route('docs.show', $record),
            $record instanceof Change => route('changes.show', $record),
            $record instanceof File => route('files.show', $record),
            $record instanceof Asset => route('assets.show', $record),
            $record instanceof Location => route('locations.show', $record),
            $record instanceof VirtualMachine => route('network.vms.show', $record),
            $record instanceof Employee => route('employees.show', $record),
        };
    }

    /**
     * The record a reference links to for the signed in person, or null when it links to nothing. The editor's record
     * search (RecordSearch) offers a name only when this resolves it back to the same record.
     */
    public static function resolve(string $name): DocPage|Change|File|Asset|Location|VirtualMachine|Employee|null
    {
        return DocPage::active()->ownedHere()->where('title', $name)->first()
            ?? self::recordNamed($name)
            ?? DocPage::active()->where('title', $name)->first();
    }

    /** The record other than a page that a reference links to for the signed in person. */
    private static function recordNamed(string $name): Change|File|Asset|Location|VirtualMachine|Employee|null
    {
        $tenant = app(Tenancy::class)->tenant();
        if (auth()->user()?->can('changes.view') && $tenant->hasFeature(Feature::ChangeLog) && ($change = Change::where('title', $name)->latest('id')->first())) {
            return $change;
        }
        if (auth()->user()?->can('files.view') && $tenant->hasFeature(Feature::Files) && ($file = File::active()->where('name', $name)->first())) {
            return $file;
        }
        if (auth()->user()?->can('assets.view') && ($asset = Asset::where('asset_tag', $name)->first())) {
            return $asset;
        }
        if ($location = Location::where('name', $name)->first()) {
            return auth()->user()?->can('view', $location) ? $location : null;
        }
        // A virtual machine by its name, when exactly one has it.
        if (auth()->user()?->can('network.view') && ($machines = VirtualMachine::where('name', $name)->limit(2)->get())->count() === 1) {
            return $machines->first();
        }
        if (auth()->user()?->can('employees.view') && ($employee = Employee::where('name', $name)->orWhere('email', strtolower($name))->first())) {
            return $employee;
        }

        return null;
    }

    /**
     * The active pages of the client being worked in that reference this name, for the equipment, person and location pages.
     *
     * @return Collection<int, DocPage>
     */
    public static function pagesMentioning(?string ...$names)
    {
        $names = array_values(array_filter($names, filled(...)));
        if ($names === []) {
            return new Collection;
        }

        return DocPage::active()->ownedHere()->where(function ($q) use ($names) {
            foreach ($names as $name) {
                $q->orWhere('body', 'like', '%[['.addcslashes($name, '%_\\').']]%');
            }
        })->orderBy('title')->limit(20)->get(['id', 'public_id', 'title']);
    }
}
