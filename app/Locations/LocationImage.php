<?php

namespace App\Locations;

use App\Audit\Audit;
use App\Auth\Actor;
use App\Files\DeleteFile;
use App\Files\RecordPhotos;
use App\Files\RemoteImage;
use App\Files\SaveFile;
use App\Models\File;
use App\Models\Location;
use App\Models\User;
use App\Tenancy\OrganizationScope;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * The one image of a location, such as the front of the building. Not a gallery: setting a new image deletes the old
 * one's content through DeleteFile, and removing it does the same. The image goes through RecordPhotos, so the
 * company's own storage, its storage limit, the plan's Files and files.manage apply, and the photo is turned upright
 * with its location and camera details removed. An image can also come from a web address (RemoteImage), which an
 * assistant uses for images it found on a page; the audit entry keeps the address. The image's focus point is the part
 * the location page's header keeps in view; a new image, or none, starts centered.
 */
class LocationImage
{
    public function __construct(private readonly RecordPhotos $photos, private readonly DeleteFile $delete, private readonly RemoteImage $remote) {}

    /** Setting and removing the image need what adding a photo needs: files.manage and the plan's Files. */
    public static function authorize(?Actor $actor): void
    {
        SaveFile::authorize($actor);
    }

    /**
     * Makes $upload the location's image, deleting the one it replaces. $from says where it came from in the audit
     * entry: "their phone", or the address it was fetched from.
     *
     * @throws ValidationException
     */
    public function set(?Actor $actor, Location $location, UploadedFile $upload, ?User $by, ?string $from = null): File
    {
        self::authorize($actor);
        $old = $location->image;
        $file = $this->photos->add($actor, $location, $upload, $by, $location->name.' image '.now()->format('Y-m-d H.i'),
            array_filter(['as' => 'the location image', 'from' => $from]));

        $this->link($actor, $location, $file, $old, $by, $from);

        return $file;
    }

    /**
     * Makes a photo this company already stores the location's image, deleting the one it replaces, and links it to the
     * location as its photo when it is not already. $from says where it came from in the audit entry.
     *
     * @throws ValidationException when the file is not an image this company holds, belongs to another client, or is
     *                             another location's image
     */
    public function useStored(?Actor $actor, Location $location, File $file, ?User $by, ?string $from = null): File
    {
        self::authorize($actor);
        if ((int) $file->tenant_id !== (int) $location->tenant_id || ! $file->isImage()) {
            throw ValidationException::withMessages(['image' => 'That file is not an image this company holds.']);
        }
        RecordPhotos::sameClient($location, $file);
        if (Location::withoutGlobalScope(OrganizationScope::class)->where('image_file_id', $file->getKey())->whereKeyNot($location->getKey())->exists()) {
            throw ValidationException::withMessages(['image' => 'That image is already another location\'s image.']);
        }
        $old = $location->image;
        if ($old?->is($file)) {
            return $file;
        }
        if (! $this->photos->for($location)->contains($file)) {
            $this->photos->attach($actor, $location, $file, array_filter(['as' => 'the location image', 'from' => $from]));
        }
        $this->link($actor, $location, $file, $old, $by, $from);

        return $file;
    }

    /** Points the location at $file, records it, and deletes the image it replaces. */
    private function link(?Actor $actor, Location $location, File $file, ?File $old, ?User $by, ?string $from): void
    {
        $location->forceFill(['image_file_id' => $file->getKey(), 'image_focus_x' => null, 'image_focus_y' => null])->save();
        $location->setRelation('image', $file);
        Audit::record('location', 'image_set', $location, array_filter([
            'file' => $file->public_id, 'name' => $file->name, 'from' => $from, 'replaced' => $old?->name,
        ]));

        if ($old !== null) {
            ($this->delete)($actor, $old, $by);
        }
    }

    /**
     * Sets the point of the image the header keeps in view: $x and $y are whole percentages of its width and height,
     * from its top left corner.
     *
     * @throws ValidationException when the location has no image or either value is not a whole number from 0 to 100
     */
    public function focus(?Actor $actor, Location $location, mixed $x, mixed $y): void
    {
        self::authorize($actor);
        $file = $location->image;
        if ($file === null) {
            throw ValidationException::withMessages(['image' => 'This location has no image to focus.']);
        }
        $point = Validator::make(['x' => $x, 'y' => $y], ['x' => ['required', 'integer', 'between:0,100'], 'y' => ['required', 'integer', 'between:0,100']],
            ['integer' => 'The :attribute of the focus point must be a whole number.', 'between' => 'The :attribute of the focus point must be between 0 and 100.'])
            ->validate();
        [$x, $y] = [(int) $point['x'], (int) $point['y']];

        $location->forceFill(['image_focus_x' => $x, 'image_focus_y' => $y])->save();
        Audit::record('location', 'image_focus_set', $location, ['file' => $file->public_id, 'name' => $file->name, 'x' => $x, 'y' => $y]);
    }

    /**
     * Fetches the image at a web address and sets it. Checked before anything is fetched, so a refused actor never
     * makes TekStacks reach out.
     *
     * @throws ValidationException
     */
    public function fromUrl(?Actor $actor, Location $location, string $url, ?User $by): File
    {
        self::authorize($actor);
        $upload = $this->remote->fetch($url);
        try {
            return $this->set($actor, $location, $upload, $by, mb_substr(trim($url), 0, 2048));
        } finally {
            @unlink($upload->getRealPath() ?: $upload->getPathname());
        }
    }

    /** Takes the image off the location and deletes its content; the file's record stays under Files, Deleted. */
    public function remove(?Actor $actor, Location $location, ?User $by): void
    {
        self::authorize($actor);
        $old = $location->image;
        if ($old === null) {
            return;
        }

        $location->forceFill(['image_file_id' => null, 'image_focus_x' => null, 'image_focus_y' => null])->save();
        $location->setRelation('image', null);
        Audit::record('location', 'image_removed', $location, ['file' => $old->public_id, 'name' => $old->name]);
        ($this->delete)($actor, $old, $by);
    }
}
