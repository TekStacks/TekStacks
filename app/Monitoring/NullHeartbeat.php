<?php

namespace App\Monitoring;

/** The core's default with no monitoring package installed: every report is dropped. */
final class NullHeartbeat implements Heartbeat
{
    public function ping(string $job, ?int $size = null): void {}

    public function fail(string $job, string $message): void {}
}
