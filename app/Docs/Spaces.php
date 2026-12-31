<?php

namespace App\Docs;

use App\Auth\Actor;
use App\Features\Feature;
use App\Models\DocPage;
use App\Models\DocSpace;
use App\Models\DocSpaceStar;
use App\Models\User;
use App\Tenancy\OrganizationScope;
use App\Tenancy\Tenancy;
use App\Writes\Authorize;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The one way documentation spaces are written. Each write needs the plan's documentation and docs.manage, or
 * docs.view for a person's own star, and is audited through the model. The company's own spaces are starred from inside a
 * client too, and refuse every other write there.
 */
class Spaces
{
    /** The space a page goes in when nobody chose one. */
    public const GENERAL = 'General';

    /**
     * A space in the current client, or in $organizationId, with its home page: an empty page of the same name.
     * It goes A to Z among spaces nobody arranged, and last once someone did, unless $sort gives its place.
     *
     * @param  ?User  $by  who the home page is recorded against
     *
     * @throws ValidationException when the name is blank, or the name or description too long
     */
    public function create(?Actor $actor, string $name, ?string $description = null, ?User $by = null, ?int $organizationId = null, ?int $sort = null): DocSpace
    {
        SavePage::authorize($actor);
        [$name, $description] = self::validated($name, $description);

        return DB::transaction(function () use ($actor, $name, $description, $by, $organizationId, $sort) {
            $space = new DocSpace(['name' => $name, 'description' => $description]);
            $space->organization_id = $organizationId ?? app(Tenancy::class)->organization()->getKey();
            $last = (int) DocSpace::withoutGlobalScope(OrganizationScope::class)->where('organization_id', $space->organization_id)->max('sort');
            $space->sort = $sort ?? ($last === 0 ? 0 : $last + 1);
            $space->save();

            $home = new DocPage;
            $home->organization_id = $space->organization_id;
            $space->homePage()->associate(app(SavePage::class)($actor, $home, $name, null, null, $by, space: $space));
            $space->save();

            return $space;
        });
    }

    /**
     * A new name and description for $space. Its home page is renamed along while its title is still the space's name.
     *
     * @param  ?User  $by  who the home page's revision is recorded against
     *
     * @throws ValidationException when the name is blank, or the name or description too long
     */
    public function update(?Actor $actor, DocSpace $space, string $name, ?string $description, ?User $by = null): DocSpace
    {
        SavePage::authorize($actor, $space);
        [$name, $description] = self::validated($name, $description);

        return DB::transaction(function () use ($actor, $space, $name, $description, $by) {
            $home = $space->homePage;
            if ($home->title === $space->name && $home->title !== $name) {
                app(SavePage::class)($actor, $home, $name, $home->body, null, $by);
            }
            $space->fill(['name' => $name, 'description' => $description])->save();

            return $space;
        });
    }

    /**
     * Takes a space out of the list with every page in it, or puts it back with the pages archived along with it. A page
     * archived earlier on its own stays archived.
     */
    public function archive(?Actor $actor, DocSpace $space, bool $archived = true): DocSpace
    {
        SavePage::authorize($actor, $space);
        if (($space->archived_at !== null) === $archived) {
            return $space;
        }

        return DB::transaction(function () use ($actor, $space, $archived) {
            $space->forceFill(['archived_at' => $archived ? now() : null])->save();
            app(SavePage::class)->archiveWithSpace($actor, $space, $archived);

            return $space;
        });
    }

    /**
     * Puts the current client's active spaces in the order given. Any left out follow, in the order they had.
     *
     * @param  array<int, DocSpace>  $spaces
     */
    public function reorder(?Actor $actor, array $spaces): void
    {
        SavePage::authorize($actor, ...$spaces);

        DB::transaction(function () use ($spaces) {
            collect($spaces)->concat(DocSpace::active()->ownedHere()->inOrder()->get())->unique(fn (DocSpace $space) => $space->getKey())->values()
                ->each(function (DocSpace $space, int $i) {
                    $space->forceFill(['sort' => $i + 1])->save();
                });
        });
    }

    /** Stars $space for $user alone, or takes their star off. */
    public function star(User $user, DocSpace $space, bool $starred = true): void
    {
        Authorize::to($user, 'docs.view', Feature::Documentation);
        $star = $space->stars()->where('user_id', $user->getKey())->first();
        if ($starred && $star === null) {
            DocSpaceStar::create(['doc_space_id' => $space->getKey(), 'user_id' => $user->getKey()]);
        } elseif (! $starred && $star !== null) {
            $star->delete();
        }
    }

    /** The General space of a client (the current one when null), made when there is none. */
    public function general(?Actor $actor, ?int $organizationId, ?User $by = null): DocSpace
    {
        return DocSpace::withoutGlobalScope(OrganizationScope::class)->active()->where('organization_id', $organizationId)
            ->whereRaw('LOWER(name) = ?', [mb_strtolower(self::GENERAL)])->orderBy('id')->first()
            ?? $this->create($actor, self::GENERAL, by: $by, organizationId: $organizationId);
    }

    /** @return array{0: string, 1: ?string} the name and description, trimmed */
    private static function validated(string $name, ?string $description): array
    {
        $name = trim($name);
        $description = trim((string) $description);
        if ($name === '') {
            throw ValidationException::withMessages(['name' => 'Name the space.']);
        }
        if (mb_strlen($name) > 255) {
            throw ValidationException::withMessages(['name' => 'Space names are up to 255 characters.']);
        }
        if (mb_strlen($description) > 255) {
            throw ValidationException::withMessages(['description' => 'Descriptions are up to 255 characters.']);
        }

        return [$name, $description === '' ? null : $description];
    }
}
