<?php

namespace App\Audit;

use App\Support\PublicId;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Facades\CauserResolver;

/**
 * Records what is not a model write: sign in, sign out, a failed sign in, an
 * export. Model writes are recorded by the Audited trait, never by hand.
 */
class Audit
{
    /**
     * @param  array<string, mixed>  $properties
     */
    public static function record(string $logName, string $event, ?Model $subject = null, array $properties = []): Activity
    {
        $logger = activity($logName)->event($event)->withProperties($properties);

        if ($subject !== null) {
            $logger->performedOn($subject);
        }

        return $logger->log("{$logName}.{$event}");
    }

    /**
     * One entry per subject, written in bulk inserts rather than a query per subject, for a write that changes many
     * records at once (a status moved to another role). Each entry is what record() would write for its subject.
     *
     * @param  iterable<Model>  $subjects
     * @param  array<string, mixed>  $properties
     */
    public static function recordMany(string $logName, string $event, iterable $subjects, array $properties = []): void
    {
        $template = new Activity(['log_name' => $logName, 'event' => $event, 'description' => "{$logName}.{$event}", 'properties' => $properties]);
        if ($causer = CauserResolver::resolve()) {
            $template->causer()->associate($causer);
        }
        $now = $template->freshTimestamp();

        $rows = [];
        foreach ($subjects as $subject) {
            $entry = $template->replicate()->forceFill([
                'public_id' => PublicId::generate(Activity::PUBLIC_ID_PREFIX),
                'subject_type' => $subject->getMorphClass(),
                'subject_id' => $subject->getKey(),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $entry->fillContext($subject);
            $rows[] = $entry->getAttributes();
        }

        foreach (array_chunk($rows, 500) as $chunk) {
            Activity::query()->insert($chunk);
        }
    }

    /**
     * Run a callback with every entry it writes attributed to $actorType, and what the actor acted through ($via, the
     * assistant's name for `mcp`).
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public static function as(string $actorType, callable $callback, ?string $via = null): mixed
    {
        return app(AuditContext::class)->as($actorType, $callback, $via);
    }
}
