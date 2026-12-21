<?php

namespace App\Http\Controllers\Assets;

use App\Labels\StatusTag;
use App\Models\Asset;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\Response;

/**
 * Status tags by link: ?kind= picks one (otherwise each device's state does), ?size= a
 * label size, ?for= who a staged device is for, ?format=zpl with ?dpi= for a Zebra. Opens inline, ready to print.
 */
class StatusTagController
{
    public function one(Asset $asset, Request $request, StatusTag $tags): Response
    {
        return $this->respond(collect([$asset]), $request, $tags, $asset->asset_tag ?: 'tag');
    }

    /** ?assets=ast_..,ast_.. from a list's selection, each the tag its state calls for. */
    public function many(Request $request, StatusTag $tags): Response
    {
        $ids = array_slice(array_filter(explode(',', (string) $request->query('assets'))), 0, 200);
        $assets = Asset::whereIn('public_id', $ids)->with(['manufacturer', 'currentCustody.employee', 'sanitizedBy'])->get()
            ->filter(fn (Asset $asset) => $request->user()->can('view', $asset))
            ->sortBy(fn (Asset $asset) => array_search($asset->public_id, $ids, true))->values();
        abort_if($assets->isEmpty(), 404);

        return $this->respond($assets, $request, $tags, 'status-tags');
    }

    /** @param  Collection<int, Asset>  $assets */
    private function respond(Collection $assets, Request $request, StatusTag $tags, string $name): Response
    {
        $kind = array_key_exists((string) $request->query('kind'), StatusTag::KINDS) ? (string) $request->query('kind') : null;
        $size = (string) $request->query('size', StatusTag::DEFAULT_SIZE);
        $for = mb_substr((string) $request->query('for', ''), 0, 80) ?: null;
        $file = preg_replace('/[^A-Za-z0-9._-]+/', '-', $name);

        if ($request->query('format') === 'zpl') {
            $dpi = in_array((int) $request->query('dpi'), [203, 300, 600], true) ? (int) $request->query('dpi') : 203;

            return response($tags->zpl($assets, $kind, $size, $dpi, $request->user(), $for), 200, [
                'Content-Type' => 'text/plain; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="'.$file.'.zpl"']);
        }

        return response($tags->pdf($assets, $kind, $size, $request->user(), $for), 200, [
            'Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.$file.'.pdf"']);
    }
}
