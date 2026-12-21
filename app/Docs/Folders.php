<?php

namespace App\Docs;

use App\Auth\Actor;
use App\Models\DocFolder;
use App\Models\DocPage;
use App\Tenancy\OrganizationScope;
use App\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The one way documentation folders are written. Each write needs docs.manage and the plan's documentation, as SavePage
 * does, and is audited through the model. Names are unique among a client's folders at one level, compared without
 * case, and never contain "/", which separates the levels of an API or MCP folder path.
 */
class Folders
{
    /** A folder in the current client's library, at the top or inside $parent. */
    public function create(?Actor $actor, string $name, ?DocFolder $parent): DocFolder
    {
        SavePage::authorize($actor);

        $tenancy = app(Tenancy::class);
        if ($parent !== null && ! $tenancy->viewingAllOrganizations() && (int) $parent->organization_id !== (int) $tenancy->organization()->getKey()) {
            throw ValidationException::withMessages(['parent' => 'That folder belongs to another client.']);
        }
        $organizationId = (int) ($parent?->organization_id ?? $tenancy->organization()->getKey());
        $name = self::name($name, $organizationId, $parent);

        $folder = new DocFolder(['name' => $name]);
        $folder->organization_id = $organizationId;
        $folder->parent()->associate($parent);
        $folder->save();

        return $folder;
    }

    /** A new name for $folder. Its pages follow without being edited, since they hold the folder, not its name. */
    public function rename(?Actor $actor, DocFolder $folder, string $name): DocFolder
    {
        SavePage::authorize($actor);
        self::inClient($folder);

        $folder->name = self::name($name, (int) $folder->organization_id, $folder->parent, $folder);
        $folder->save();

        return $folder;
    }

    /**
     * Puts $folder inside $parent, or at the top level when null. Everything inside it moves along, since its folders
     * and pages hold it, not its place. Refused under itself or one of its own folders, and beside a folder of the same
     * name.
     */
    public function move(?Actor $actor, DocFolder $folder, ?DocFolder $parent): DocFolder
    {
        SavePage::authorize($actor);
        self::inClient($folder);
        if ($parent !== null && (int) $parent->organization_id !== (int) $folder->organization_id) {
            throw ValidationException::withMessages(['parent' => 'That folder belongs to another client.']);
        }

        return DB::transaction(function () use ($folder, $parent) {
            $seen = [];
            for ($above = $parent; $above !== null && ! isset($seen[$above->getKey()]); $above = DocFolder::withoutGlobalScope(OrganizationScope::class)->find($above->parent_id)) {
                if ((int) $above->getKey() === (int) $folder->getKey()) {
                    throw ValidationException::withMessages(['parent' => 'A folder cannot move under itself or one of its own folders.']);
                }
                $seen[$above->getKey()] = true;
            }

            self::name($folder->name, (int) $folder->organization_id, $parent, $folder);
            $folder->parent()->associate($parent);
            $folder->save();

            return $folder;
        });
    }

    /**
     * Deletes an empty folder: no folders and no pages, archived ones included. It holds nothing and nothing links to
     * it, so it is removed rather than archived. The deletion is audited through the model.
     */
    public function remove(?Actor $actor, DocFolder $folder): void
    {
        SavePage::authorize($actor);
        self::inClient($folder);

        DB::transaction(function () use ($folder) {
            $holds = match (true) {
                DocFolder::withoutGlobalScope(OrganizationScope::class)->where('parent_id', $folder->getKey())->lockForUpdate()->exists() => 'a folder',
                DocPage::withoutGlobalScope(OrganizationScope::class)->where('folder_id', $folder->getKey())->lockForUpdate()->exists() => 'a page (archived pages count)',
                default => null,
            };
            if ($holds !== null) {
                throw ValidationException::withMessages(['folder' => "{$folder->name} still holds {$holds}. Move or remove what is in it first."]);
            }

            $folder->delete();
        });
    }

    /**
     * The folder a path such as "Windows Procedures/Disks" names in the current client, each level found without case
     * and any missing one created, as create() does. Blank levels are skipped; an empty path is the top level (null).
     * For the API and MCP, which set a page's folder by path.
     */
    public function atPath(?Actor $actor, ?string $path): ?DocFolder
    {
        SavePage::authorize($actor);
        $names = self::levels($path);
        foreach ($names as $name) {
            if (mb_strlen($name) > 255) {
                throw ValidationException::withMessages(['folder' => 'Folder names are up to 255 characters.']);
            }
        }

        $organizationId = (int) app(Tenancy::class)->organization()->getKey();
        $folder = null;
        foreach ($names as $name) {
            $folder = DocFolder::withoutGlobalScope(OrganizationScope::class)
                ->where('organization_id', $organizationId)
                ->where('parent_id', $folder?->getKey())
                ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
                ->first() ?? $this->create($actor, $name, $folder);
        }

        return $folder;
    }

    /**
     * A folder path's levels, trimmed, blank ones left out.
     *
     * @return list<string>
     */
    public static function levels(?string $path): array
    {
        return array_values(array_filter(array_map('trim', explode('/', (string) $path)), fn (string $name) => $name !== ''));
    }

    /** Refuses a folder outside the client being viewed. */
    private static function inClient(DocFolder $folder): void
    {
        $tenancy = app(Tenancy::class);
        if (! $tenancy->viewingAllOrganizations() && (int) $folder->organization_id !== (int) $tenancy->organization()->getKey()) {
            throw ValidationException::withMessages(['folder' => 'That folder belongs to another client.']);
        }
    }

    /**
     * The trimmed name, refused when blank, too long, holding a "/" (the API and MCP folder path separator, so a path
     * is never ambiguous), or already used beside it ($folder itself excepted).
     */
    private static function name(string $name, int $organizationId, ?DocFolder $parent, ?DocFolder $folder = null): string
    {
        $name = trim($name);
        if ($name === '') {
            throw ValidationException::withMessages(['name' => 'Name the folder.']);
        }
        if (mb_strlen($name) > 255) {
            throw ValidationException::withMessages(['name' => 'Folder names are up to 255 characters.']);
        }
        if (str_contains($name, '/')) {
            throw ValidationException::withMessages(['name' => 'A folder name cannot contain "/", since the API and MCP use it to separate folders in a path.']);
        }

        $taken = DocFolder::withoutGlobalScope(OrganizationScope::class)
            ->where('organization_id', $organizationId)
            ->where('parent_id', $parent?->getKey())
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->when($folder, fn ($q) => $q->whereKeyNot($folder->getKey()))
            ->exists();
        if ($taken) {
            throw ValidationException::withMessages(['name' => "There is already a folder named {$name} here."]);
        }

        return $name;
    }
}
