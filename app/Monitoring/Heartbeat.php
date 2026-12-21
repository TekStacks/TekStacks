<?php

namespace App\Monitoring;

use Illuminate\Container\Attributes\Bind;

/**
 * Where scheduled jobs report that they ran, for an outside monitor that alerts when one stops or fails. The core's
 * default does nothing; a monitoring package binds its own.
 *
 * Schedule lines report through it with `->heartbeat('job-name')` (ScheduleHeartbeats). A job that reports from inside
 * itself, such as a backup reporting its dump's size, calls it directly.
 *
 * @api
 */
#[Bind(NullHeartbeat::class)]
interface Heartbeat
{
    /** The job ran and succeeded. $size is optional, for jobs such as backups that report how much they wrote. */
    public function ping(string $job, ?int $size = null): void;

    /** The job ran and failed. The message may be shown on alerts, so it is a summary, never an exception's text. */
    public function fail(string $job, string $message): void;
}
