<?php

namespace App\Models;

use App\Audit\Audited;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Contracts\LoggablePipe;
use Spatie\Activitylog\EventLogBag;

/**
 * One value from a package's settings manifest. A sensitive value is stored encrypted, and `encrypted` says so, so
 * a later manifest change never leaves a value unreadable. Written only by App\Admin\Packages. Audited by the model;
 * an encrypted value is logged as `(encrypted)`, never as its ciphertext or its plain text.
 */
class PackageSetting extends Model
{
    use Audited;

    protected $fillable = ['package', 'key', 'value', 'encrypted'];

    protected function casts(): array
    {
        return ['encrypted' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::addLogChange(new class implements LoggablePipe
        {
            public function handle(EventLogBag $event, Closure $next): EventLogBag
            {
                if ($event->model instanceof PackageSetting && $event->model->encrypted) {
                    foreach (['attributes', 'old'] as $set) {
                        if (array_key_exists('value', $event->changes[$set] ?? [])) {
                            $event->changes[$set]['value'] = '(encrypted)';
                        }
                    }
                }

                return $next($event);
            }
        });
    }
}
