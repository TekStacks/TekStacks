<?php

namespace App\Models;

use App\Assets\CustomFieldTargets;
use App\Assets\FieldKind;
use App\Audit\Audited;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\Concerns\BelongsToTenant;
use App\Tenancy\OrganizationScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use LogicException;

/**
 * A custom field a tenant tracks on its equipment (for every type or the types it names), its vendors, its locations, its virtual
 * machines or a record kind a package adds (CustomFieldTargets). The key is fixed at creation so stored
 * values never lose their field; archiving hides the field and keeps the values.
 */
class AssetField extends Model
{
    use HasPublicId;

    public const PUBLIC_ID_PREFIX = 'fld';

    use Audited;
    use BelongsToTenant;

    protected $fillable = ['applies_to', 'label', 'help', 'kind', 'options', 'required', 'sort'];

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

    private bool $changesKind = false;

    /** Sets another kind, for the next save. Any other change of kind is refused, so stored values keep their meaning. */
    public function changeKind(FieldKind $kind): void
    {
        $this->changesKind = true;
        $this->kind = $kind;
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
            if ($field->isDirty('key') || ($field->isDirty('kind') && ! $field->changesKind)) {
                throw new LogicException('A custom field keeps its key and kind; archive it and add a new one instead.');
            }
            $field->changesKind = false;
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

    /** Equipment fields that apply to a type: those for every type plus those naming it. */
    public function scopeForType(Builder $query, mixed $typeId): void
    {
        $query->where('applies_to', 'equipment')
            ->where(fn (Builder $q) => $q->whereDoesntHave('types')->when($typeId, fn ($q) => $q->orWhereHas('types', fn ($t) => $t->whereKey($typeId))));
    }

    /** Fields for equipment, vendors, locations or virtual machines. */
    public function scopeFor(Builder $query, string $appliesTo): void
    {
        $query->where('applies_to', $appliesTo);
    }

    /** @return BelongsToMany<AssetType, $this> the equipment types it applies to; none means every type */
    public function types(): BelongsToMany
    {
        return $this->belongsToMany(AssetType::class);
    }

    /** A stored value as a person reads it. One entered while the field was of another kind reads as it did then. */
    public function display(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_string($value) && preg_match('/^'.Employee::PUBLIC_ID_PREFIX.'_\w+$/', $value)) {
            $name = Employee::withoutGlobalScope(OrganizationScope::class)->where('public_id', $value)->value('name');

            return $name ?? ($this->kind === FieldKind::Employee ? 'a removed record' : $value);
        }

        return match (true) {
            is_bool($value), $this->kind === FieldKind::Boolean && in_array($value, [0, 1, '0', '1'], true) => $value ? 'Yes' : 'No',
            $this->kind === FieldKind::Date && strtotime((string) $value) !== false => Carbon::parse($value)->toFormattedDateString(),
            is_scalar($value) => (string) $value,
            default => 'a removed record',
        };
    }
}
