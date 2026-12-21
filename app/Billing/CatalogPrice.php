<?php

namespace App\Billing;

/**
 * One active price of a plan in the PlanCatalog, in cents. A price with tiers is volume pricing with cents
 * as every tier's flat rate: the bill is the base plus every seat at the rate of the tier the seat count
 * falls in.
 *
 * @api
 */
final readonly class CatalogPrice
{
    /** @param  list<array{up_to: int|null, unit_cents: int}>  $tiers */
    public function __construct(
        public string $interval,
        public int $cents,
        public array $tiers,
        public bool $perSeat,
    ) {}

    public static function dollars(int $cents): string
    {
        return '$'.number_format($cents / 100, $cents % 100 ? 2 : 0);
    }

    public function isTiered(): bool
    {
        return $this->tiers !== [];
    }

    /** The rate for each seat at this seat count, in cents; the price itself when it has no tiers. */
    public function unitCentsFor(int $seats): int
    {
        if (! $this->isTiered()) {
            return $this->cents;
        }

        foreach ($this->tiers as $tier) {
            if ($tier['up_to'] === null || $seats <= (int) $tier['up_to']) {
                return (int) $tier['unit_cents'];
            }
        }

        return (int) last($this->tiers)['unit_cents'];
    }

    /** What this many seats are billed, in cents. */
    public function totalCentsFor(int $seats): int
    {
        return match (true) {
            $this->isTiered() => $this->cents + $seats * $this->unitCentsFor($seats),
            $this->perSeat => $this->cents * $seats,
            default => $this->cents,
        };
    }

    /** "1 to 4 at $19, 5 to 15 at $17, 16 and up at $16" */
    public function tierLine(): string
    {
        $from = 1;

        return collect($this->tiers)->map(function (array $tier) use (&$from) {
            $range = $tier['up_to'] === null ? "{$from} and up" : "{$from} to {$tier['up_to']}";
            $from = (int) $tier['up_to'] + 1;

            return $range.' at '.self::dollars((int) $tier['unit_cents']);
        })->join(', ');
    }

    public function display(): string
    {
        if ($this->isTiered()) {
            return self::dollars($this->cents).' base + per team member a '.$this->interval.': '.$this->tierLine();
        }

        return self::dollars($this->cents).($this->perSeat ? ' a team member' : '').' a '.$this->interval;
    }
}
