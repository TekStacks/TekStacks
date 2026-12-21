<?php

namespace App\Models;

use App\Assets\CustomFieldTargets;
use App\Assets\FieldKind;
use App\Audit\Audited;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use LogicException;

/**
 * A custom field a tenant tracks on its equipment (for every type or one), its vendors, its locations, its virtual
 * machines or a record kind a package adds (CustomFieldTargets). The key is fixed at creation so stored
 * values never lose their field; archiving hides the field and keeps the values.
 */
class AssetField extends Model
{
    use HasPublicId;

    public const PUBLIC_ID_PREFIX = 'fld';

    use Audited;
    use BelongsToTenant;

    protected $fillable = ['applies_to', 'asset_type_id', 'label', 'help', 'kind', 'options', 'required', 'sort'];

    protected $attributes = ['applies_to' => 'equipment'];

    protected function casts(): array
    {
        return [
            'kind' => FieldKind::class,
            'options' => 'array',
            'required' => 'boolean',
            'archived_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (AssetField $field) {
            $base = Str::limit(Str::slug($field->label, '_'), 50, '') ?: 'field';
            $key = $base;

            for ($i = 2; static::where('key', $key)->exists(); $i++) {
                $key = "{$base}_{$i}";
            }

            $field->key = $key;
        });

        static::updating(function (AssetField $field) {
            if ($field->isDirty('key') || $field->isDirty('kind')) {
                throw new LogicException('A custom field keeps its key and kind; archive it and add a new one instead.');
            }
        });
    }

    /** @return list<string> what the v1 API lists and accepts: the targets registered for it (CustomFieldTargets). */
    public static function apiAppliesTo(): array
    {
        return app(CustomFieldTargets::class)->api();
    }

    public function scopeActive(Builder $query): void
    {
        $query->whereNull('archived_at');
    }

    /** Equipment fields that apply to a type: those for every type plus that type's own. */
    public function scopeForType(Builder $query, mixed $typeId): void
    {
        $query->where('applies_to', 'equipment')
            ->where(fn (Builder $q) => $q->whereNull('asset_type_id')->when($typeId, fn ($q) => $q->orWhere('asset_type_id', $typeId)));
    }

    /** Fields for equipment, vendors, locations or virtual machines. */
    public function scopeFor(Builder $query, string $appliesTo): void
    {
        $query->where('applies_to', $appliesTo);
    }

    /** @return BelongsTo<AssetType, $this> */
    public function type(): BelongsTo
    {
        return $this->belongsTo(AssetType::class, 'asset_type_id');
    }

    /** A stored value as a person reads it. */
    public function display(mixed $value): ?string
    {
        return match (true) {
            $value === null || $value === '' => null,
            $this->kind === FieldKind::Boolean => $value ? 'Yes' : 'No',
            $this->kind === FieldKind::Date => Carbon::parse($value)->toFormattedDateString(),
            default => (string) $value,
        };
    }
}
