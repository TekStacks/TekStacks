<?php

namespace App\Http\Controllers\Assets;

use App\Labels\LabelRenderer;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\LabelTemplate;
use App\Models\Manufacturer;

/** A template's label for a sample piece of equipment, as a PDF in the browser. Marks nothing printed. */
class LabelPreviewController
{
    public function __invoke(LabelTemplate $template, LabelRenderer $renderer)
    {
        $sample = Asset::query()->whereNotNull('asset_tag')->where('asset_tag', '!=', '')->with(['type', 'manufacturer'])->first();
        if (! $sample) {
            $sample = new Asset(['asset_tag' => 'IT-00042', 'model' => 'Latitude 5440', 'serial_number' => 'ABC1234', 'name' => 'ACCT-LT-07']);
            $sample->setRelation('type', AssetType::whereNull('tenant_id')->where('key', 'laptop')->first());
            $sample->setRelation('manufacturer', Manufacturer::whereNull('tenant_id')->where('name', 'Dell')->first());
        }

        return response($renderer->pdf(collect([$sample]), $template), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="preview.pdf"',
        ]);
    }
}
