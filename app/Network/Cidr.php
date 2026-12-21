<?php

namespace App\Network;

use InvalidArgumentException;

/**
 * A network in CIDR form, IPv4 or IPv6. Addresses are compared as packed binary strings of equal length (4 or 16
 * bytes), so ordering and containment are plain string comparisons and no big integer extension is needed.
 */
final class Cidr
{
    private function __construct(
        public readonly string $start,     // packed network address
        public readonly string $end,       // packed broadcast or last address
        public readonly int $prefix,
        public readonly int $version,
    ) {}

    public static function parse(string $cidr): self
    {
        $cidr = trim($cidr);
        if (! preg_match('#^([0-9a-fA-F:.]+)/(\d{1,3})$#', $cidr, $m) || ($packed = @inet_pton($m[1])) === false) {
            throw new InvalidArgumentException('Enter a network such as 10.0.5.0/24 or 2001:db8::/64.');
        }

        $bits = strlen($packed) * 8;
        $prefix = (int) $m[2];
        if ($prefix > $bits) {
            throw new InvalidArgumentException("The prefix can be at most /{$bits}.");
        }

        $mask = self::mask(strlen($packed), $prefix);

        return new self($packed & $mask, $packed | ~$mask, $prefix, strlen($packed) === 4 ? 4 : 6);
    }

    /** "10.0.5.0/24", with the host bits cleared. */
    public function __toString(): string
    {
        return inet_ntop($this->start).'/'.$this->prefix;
    }

    public function contains(string $address): bool
    {
        $packed = self::pack($address);

        return $packed !== null && strlen($packed) === strlen($this->start) && $packed >= $this->start && $packed <= $this->end;
    }

    public function overlaps(self $other): bool
    {
        return $this->version === $other->version && $this->start <= $other->end && $other->start <= $this->end;
    }

    /** Usable host addresses (IPv4 leaves out network and broadcast above /31); capped for IPv6. */
    public function hostCount(): float
    {
        $hostBits = ($this->version === 4 ? 32 : 128) - $this->prefix;
        $total = 2 ** $hostBits;

        return $this->version === 4 && $this->prefix < 31 ? $total - 2 : $total;
    }

    /** The first usable address. */
    public function firstHost(): string
    {
        return $this->version === 4 && $this->prefix < 31 ? self::increment($this->start) : $this->start;
    }

    /** The last usable address. */
    public function lastHost(): string
    {
        return $this->version === 4 && $this->prefix < 31 ? self::decrement($this->end) : $this->end;
    }

    /**
     * Up to $limit free host addresses, lowest first, skipping $used (packed) and any $skip says to.
     *
     * @param  array<string, true>  $used
     * @param  (callable(string): bool)|null  $skip  given the packed address
     * @return list<string>
     */
    public function free(array $used, int $limit = 5, ?callable $skip = null): array
    {
        $free = [];
        $address = $this->firstHost();
        $last = $this->lastHost();
        for ($scanned = 0; $address <= $last && count($free) < $limit && $scanned < 100000; $scanned++) {
            if (! isset($used[$address]) && ($skip === null || ! $skip($address))) {
                $free[] = inet_ntop($address);
            }
            if ($address === $last) {
                break;
            }
            $address = self::increment($address);
        }

        return $free;
    }

    /**
     * The fewest aligned networks covering $start to $end (packed, same length), largest first in address order: the
     * free space between subnets as networks someone could add. Stops after $limit.
     *
     * @return list<self>
     */
    public static function blocks(string $start, string $end, int $limit = 32): array
    {
        $blocks = [];
        $bytes = strlen($start);
        $bits = $bytes * 8;
        while ($start <= $end && count($blocks) < $limit) {
            for ($prefix = 0; $prefix <= $bits; $prefix++) {
                $mask = self::mask($bytes, $prefix);
                if (($start & $mask) === $start && ($start | ~$mask) <= $end) {
                    break;
                }
            }
            $block = new self($start, $start | ~$mask, $prefix, $bytes === 4 ? 4 : 6);
            $blocks[] = $block;
            if ($block->end === $end || $block->end === str_repeat("\xFF", $bytes)) {
                break;
            }
            $start = self::increment($block->end);
        }

        return $blocks;
    }

    /**
     * Whether the whole network sits inside a private or reserved range: RFC 1918, carrier grade NAT and link local for
     * IPv4, unique local and link local for IPv6. Every other network is public.
     */
    public function isPrivate(): bool
    {
        $ranges = $this->version === 4
            ? ['10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16', '100.64.0.0/10', '169.254.0.0/16']
            : ['fc00::/7', 'fe80::/10'];

        foreach ($ranges as $range) {
            $range = self::parse($range);
            if ($range->prefix <= $this->prefix && $range->start <= $this->start && $range->end >= $this->end) {
                return true;
            }
        }

        return false;
    }

    /** Whether this network holds $other entirely and is larger. */
    public function strictlyContains(self $other): bool
    {
        return $this->version === $other->version && $this->prefix < $other->prefix && $this->start <= $other->start && $this->end >= $other->end;
    }

    public static function increase(string $packed): string
    {
        return self::increment($packed);
    }

    public static function decrease(string $packed): string
    {
        return self::decrement($packed);
    }

    public static function pack(string $address): ?string
    {
        $packed = @inet_pton(trim($address));

        return $packed === false ? null : $packed;
    }

    private static function mask(int $bytes, int $prefix): string
    {
        $mask = '';
        for ($i = 0; $i < $bytes; $i++) {
            $bits = max(0, min(8, $prefix - $i * 8));
            $mask .= chr($bits === 0 ? 0 : (0xFF << (8 - $bits)) & 0xFF);
        }

        return $mask;
    }

    private static function increment(string $packed): string
    {
        for ($i = strlen($packed) - 1; $i >= 0; $i--) {
            $byte = ord($packed[$i]);
            if ($byte < 255) {
                $packed[$i] = chr($byte + 1);

                return $packed;
            }
            $packed[$i] = chr(0);
        }

        return $packed;
    }

    private static function decrement(string $packed): string
    {
        for ($i = strlen($packed) - 1; $i >= 0; $i--) {
            $byte = ord($packed[$i]);
            if ($byte > 0) {
                $packed[$i] = chr($byte - 1);

                return $packed;
            }
            $packed[$i] = chr(255);
        }

        return $packed;
    }
}
