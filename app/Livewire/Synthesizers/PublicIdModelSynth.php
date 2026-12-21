<?php

namespace App\Livewire\Synthesizers;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Livewire\Features\SupportModels\ModelSynth;

/**
 * Livewire's model synthesizer, keyed by the model's public_id instead of its integer key, so a
 * wire:snapshot never reveals how many of anything exist. Models without a public_id fall back
 * to Livewire's own behavior.
 */
class PublicIdModelSynth extends ModelSynth
{
    public static $key = 'mdl';

    public function dehydrate($target): array
    {
        [$data, $meta] = parent::dehydrate($target);

        if ($target->exists && $target->getRouteKeyName() !== $target->getKeyName()) {
            $meta['key'] = $target->getRouteKey();
            $meta['byRoute'] = true;
        }

        return [$data, $meta];
    }

    public function hydrate($data, $meta): Model
    {
        if (($meta['byRoute'] ?? false) && array_key_exists('key', $meta)) {
            $class = Relation::getMorphedModel($meta['class']) ?? $meta['class'];
            $instance = new $class;

            return $instance->newQuery()->where($instance->getRouteKeyName(), $meta['key'])->useWritePdo()->firstOrFail();
        }

        return parent::hydrate($data, $meta);
    }
}
