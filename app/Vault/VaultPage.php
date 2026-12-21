<?php

namespace App\Vault;

use Closure;
use Illuminate\Database\Eloquent\Model;

/**
 * @api
 */
final readonly class VaultPage
{
    /** @param  Closure(): bool  $mustConfirm */
    public function __construct(
        public string $place,
        public ?Model $subject,
        public ?int $organizationId,
        private Closure $mustConfirm,
    ) {}

    public function mustConfirm(): bool
    {
        return ($this->mustConfirm)();
    }
}
