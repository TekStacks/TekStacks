<?php

namespace App\Support\Dns;

/**
 * What one server said to one question, as plain arrays a Livewire page can hold.
 *
 * Each record is ['name', 'type', 'ttl', 'value', 'data'], where value is the record's text form and data holds its
 * parsed fields. Their text is cleaned to valid UTF-8, whatever the server sent.
 */
final class DnsAnswer
{
    /** @var list<array{name: string, type: string, ttl: int, value: string, data: array<string, mixed>}> */
    public readonly array $answer;

    /** @var list<array{name: string, type: string, ttl: int, value: string, data: array<string, mixed>}> */
    public readonly array $authority;

    /** @var list<array{name: string, type: string, ttl: int, value: string, data: array<string, mixed>}> */
    public readonly array $additional;

    /**
     * @param  list<array{name: string, type: string, ttl: int, value: string, data: array<string, mixed>}>  $answer
     * @param  list<array{name: string, type: string, ttl: int, value: string, data: array<string, mixed>}>  $authority
     * @param  list<array{name: string, type: string, ttl: int, value: string, data: array<string, mixed>}>  $additional
     */
    public function __construct(
        public readonly ?string $rcode,
        public readonly bool $authoritative = false,
        public readonly bool $recursionAvailable = false,
        array $answer = [],
        array $authority = [],
        array $additional = [],
        public readonly ?string $error = null,
        public readonly ?string $cause = null,
    ) {
        $this->answer = self::clean($answer);
        $this->authority = self::clean($authority);
        $this->additional = self::clean($additional);
    }

    /**
     * The server could not be reached, did not answer in time, or was not asked.
     *
     * @param  string  $error  why, in words a person reads
     * @param  string|null  $cause  the client's own reason, for the log
     */
    public static function unreachable(string $error, ?string $cause = null): self
    {
        return new self(null, error: $error, cause: $cause);
    }

    public function responded(): bool
    {
        return $this->rcode !== null;
    }

    public function isNoError(): bool
    {
        return $this->rcode === 'NOERROR';
    }

    /** @return list<array{name: string, type: string, ttl: int, value: string, data: array<string, mixed>}> */
    public function records(string $type, string $section = 'answer'): array
    {
        return array_values(array_filter($this->{$section}, fn (array $record) => $record['type'] === $type));
    }

    /** @return array{rcode: ?string, authoritative: bool, recursion_available: bool, answer: list<array<string, mixed>>, error: ?string, cause: ?string} */
    public function toArray(): array
    {
        return [
            'rcode' => $this->rcode,
            'authoritative' => $this->authoritative,
            'recursion_available' => $this->recursionAvailable,
            'answer' => $this->answer,
            'error' => $this->error,
            'cause' => $this->cause,
        ];
    }

    /** $value with every string in it, keys included, made valid UTF-8. */
    private static function clean(mixed $value): mixed
    {
        if (is_string($value)) {
            return mb_scrub($value, 'UTF-8');
        }
        if (! is_array($value)) {
            return $value;
        }

        $clean = [];
        foreach ($value as $key => $item) {
            $clean[is_string($key) ? mb_scrub($key, 'UTF-8') : $key] = self::clean($item);
        }

        return $clean;
    }
}
