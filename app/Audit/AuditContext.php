<?php

namespace App\Audit;

/**
 * Who is acting when it is not simply the signed in user: a directory sync, an
 * API token, a platform admin, a person through their AI assistant. Set through Audit::as().
 */
class AuditContext
{
    private ?string $actorType = null;

    /** What the person acted through, such as the assistant's name for `mcp` ("Dana Lee via Claude"). */
    private ?string $via = null;

    public function actorType(): ?string
    {
        return $this->actorType;
    }

    public function via(): ?string
    {
        return $this->via;
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function as(string $actorType, callable $callback, ?string $via = null): mixed
    {
        [$previous, $previousVia] = [$this->actorType, $this->via];
        [$this->actorType, $this->via] = [$actorType, $via];

        try {
            return $callback();
        } finally {
            [$this->actorType, $this->via] = [$previous, $previousVia];
        }
    }
}
