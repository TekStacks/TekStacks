<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\LocationResource;
use App\Locations\LocationImage;
use App\Models\Location;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * A location's one image, set from an upload or from an image's web address, and removed,
 * through App\Locations\LocationImage. Removing is an action, not a DELETE. Each needs `files.manage` and the
 * plan's Files; the class checks it again.
 *
 * @group Reference lists
 */
class LocationImageController extends ApiController
{
    /**
     * Set a location's image
     *
     * One image per location, such as the front of the building. Send the photo as multipart/form-data in a field
     * named file, or a JSON body with `url`: the address of an image on the public internet (https), which TekStacks
     * fetches itself. Either way it is turned upright, its location and camera details are removed, and it replaces
     * the image before, whose content is deleted. A fetched image must be JPEG, PNG, WebP, GIF or HEIC and at most 15 MB.
     * Needs `files.manage` and the plan's Files and snippets.
     *
     * @bodyParam url string The image's address, instead of a file. Example: https://example.com/images/westside-branch.jpg
     * @bodyParam file file The photo, instead of url, as multipart/form-data. No-example
     *
     * @apiResource App\Http\Resources\LocationResource
     */
    public function set(Request $request, string $location, LocationImage $images): JsonResponse
    {
        $location = $this->find(Location::class, $location);
        $this->workIn($location);
        $token = $this->token($request);

        $file = $request->file('file');
        if ($request->allFiles() !== []) {
            $this->body($request, []);
            $unknown = array_diff(array_keys($request->allFiles()), ['file']);
            if ($unknown !== [] || ! $file instanceof UploadedFile || ! $file->isValid()) {
                throw ValidationException::withMessages(['file' => ['Attach the photo as multipart/form-data, in a field named file.']]);
            }
            Validator::make(['file' => $file], ['file' => ['file', 'max:25600', 'mimes:jpg,jpeg,png,webp,heic,heif']])->validate();
            $images->set($token, $location, $file, $this->person($request));
        } else {
            $body = $this->body($request, ['url']);
            Validator::make($body, ['url' => ['required', 'string', 'max:2048']], ['url.required' => 'Send the image\'s address as url, or the photo as multipart/form-data in a field named file.'])->validate();
            $images->fromUrl($token, $location, (string) $body['url'], $this->person($request));
        }

        return $this->one($request, $location->fresh(), LocationResource::class);
    }

    /**
     * Remove a location's image
     *
     * The image's content is deleted; its record stays under Files, Deleted. Needs `files.manage` and the plan's Files
     * and snippets.
     *
     * @apiResource App\Http\Resources\LocationResource
     */
    public function remove(Request $request, string $location, LocationImage $images): JsonResponse
    {
        $location = $this->find(Location::class, $location);
        $this->workIn($location);
        $this->body($request, []);
        $images->remove($this->token($request), $location, $this->person($request));

        return $this->one($request, $location->fresh(), LocationResource::class);
    }
}
