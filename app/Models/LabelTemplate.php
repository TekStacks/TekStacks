<?php

namespace App\Models;

use App\Audit\Audited;
use App\Features\Feature;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\Concerns\BelongsToTenant;
use App\Tenancy\Tenancy;
use Illuminate\Database\Eloquent\Model;

/**
 * A label layout: size, printer resolution, barcode or QR, and which lines print.
 * Without the plan feature, or with no template saved, everyone gets the built in one.
 */
class LabelTemplate extends Model
{
    use Audited;
    use BelongsToTenant;
    use HasPublicId;

    public const PUBLIC_ID_PREFIX = 'lbl';

    /**
     * Common label stock, width x height in inches
     * => label. Sizes are kept to two decimals, so DYMO's 2 1/8 in is 2.13 (a tenth of a millimeter off).
     */
    public const SIZES = ['1.75x0.75' => '1.75 x 0.75 in', '2x1' => '2 x 1 in', '2.13x1' => '2 1/8 x 1 in (DYMO, 25 x 54 mm)', '2.25x1.25' => '2.25 x 1.25 in',
        '3x1' => '3 x 1 in', '1x1' => '1 x 1 in'];

    public const DPIS = [203 => '203 dpi', 300 => '300 dpi', 600 => '600 dpi'];

    public const CODES = ['code128' => 'Barcode (Code 128)', 'qr' => 'QR code', 'both' => 'Both'];

    public const LINES = ['logo' => 'Company logo, from Settings', 'owner' => 'Property of, with the company name',
        'owner_short' => 'Property of, with the short name', 'type' => 'Type', 'make_model' => 'Make and model',
        'serial' => 'Serial number', 'name' => 'Name or hostname', 'free_text' => 'Your own text',
        'managed_by' => 'Managed by, with your company name (client equipment only)'];

    protected $fillable = ['name', 'width_in', 'height_in', 'dpi', 'code', 'lines', 'free_text', 'is_default'];

    protected function casts(): array
    {
        return ['width_in' => 'float', 'height_in' => 'float', 'dpi' => 'integer', 'lines' => 'array', 'is_default' => 'boolean'];
    }

    /**
     * The standard label without label templates: the company name, a QR code and the asset tag.
     * For a client's equipment, the client's name, with Managed by and the company name.
     */
    public static function builtIn(): self
    {
        return new self(['name' => 'Standard', 'width_in' => 2.25, 'height_in' => 1.25, 'dpi' => 300, 'code' => 'qr', 'lines' => ['owner', 'managed_by']]);
    }

    /** The company's default template when its plan has templates, else the built in one. */
    public static function default(): self
    {
        $tenancy = app(Tenancy::class);
        if (! $tenancy->tenant()->hasFeature(Feature::LabelTemplates)) {
            return self::builtIn();
        }

        return self::query()->orderByDesc('is_default')->orderBy('id')->first() ?? self::builtIn();
    }

    public function sizeLabel(): string
    {
        return rtrim(rtrim(number_format($this->width_in, 2), '0'), '.').' x '.rtrim(rtrim(number_format($this->height_in, 2), '0'), '.').' in';
    }
}
