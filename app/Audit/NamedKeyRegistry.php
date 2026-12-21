<?php

namespace App\Audit;

use Illuminate\Database\Eloquent\Model;

/**
 * Foreign keys a package's audit entries carry, so history shows the linked record's name (Changes). A package adds
 * them from its service provider's boot():
 *
 *     $this->app->make(NamedKeyRegistry::class)->add('widget_id', Widget::class);
 *
 * @api
 */
final class NamedKeyRegistry
{
    /** @var array<string, class-string<Model>> */
    private array $keys = [];

    /** @param  class-string<Model>  $model */
    public function add(string $key, string $model): static
    {
        $this->keys[$key] = $model;

        return $this;
    }

    /** @return class-string<Model>|null */
    public function model(string $key): ?string
    {
        return $this->keys[$key] ?? null;
    }
}
