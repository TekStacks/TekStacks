<?php

namespace App\Audit;

use Illuminate\Support\Str;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * For every model a tenant owns. Each create, update and delete is logged
 * with the old and new value of every changed attribute. Hidden attributes
 * (passwords, tokens, secrets) are never logged, nor anything a model lists
 * in an `$auditExcept` property.
 */
trait Audited
{
    use LogsActivity;

    public function getActivitylogOptions(): LogOptions
    {
        $name = Str::snake(class_basename($this));

        return LogOptions::defaults()
            ->useLogName($name)
            ->logAll()
            ->logExcept([...$this->getHidden(), ...($this->auditExcept ?? []), 'created_at', 'updated_at'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->setDescriptionForEvent(fn (string $event) => "{$name}.{$event}");
    }
}
