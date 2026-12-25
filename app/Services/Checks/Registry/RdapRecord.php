<?php

namespace App\Services\Checks\Registry;

/**
 * The parts of an RDAP domain object a lookup reads: its dates, registrar, statuses and nameservers, and the
 * registrar's own copy.
 */
final class RdapRecord
{
    /** @param  array<mixed>  $json */
    public function __construct(private readonly array $json) {}

    /** The expiration event's date as the record gives it. */
    public function expiry(): ?string
    {
        return $this->event('expiration');
    }

    /** The registration event's date as the record gives it. */
    public function registered(): ?string
    {
        return $this->event('registration');
    }

    /** The last changed event's date as the record gives it. */
    public function updated(): ?string
    {
        return $this->event('last changed');
    }

    /** @return list<string> the domain's statuses, such as client transfer prohibited */
    public function statuses(): array
    {
        $statuses = $this->json['status'] ?? [];

        return is_array($statuses) ? array_values(array_filter($statuses, fn ($status) => is_string($status) && $status !== '')) : [];
    }

    /** @return list<string> the host names of the domain's nameservers */
    public function nameservers(): array
    {
        return array_values(array_filter(array_map(fn (array $nameserver) => is_string($nameserver['ldhName'] ?? null) ? $nameserver['ldhName'] : null,
            $this->list('nameservers')), fn (?string $name) => $name !== null && $name !== ''));
    }

    private function event(string $action): ?string
    {
        foreach ($this->list('events') as $event) {
            if (($event['eventAction'] ?? null) === $action && is_string($event['eventDate'] ?? null) && $event['eventDate'] !== '') {
                return $event['eventDate'];
            }
        }

        return null;
    }

    /** The registrar's name, or its IANA id when the record names it only by that. */
    public function registrar(): ?string
    {
        $registrar = $this->registrarEntity();
        if ($registrar === null) {
            return null;
        }
        foreach (is_array($registrar['vcardArray'][1] ?? null) ? $registrar['vcardArray'][1] : [] as $property) {
            if (is_array($property) && ($property[0] ?? null) === 'fn' && is_string($property[3] ?? null) && trim($property[3]) !== '') {
                return $property[3];
            }
        }
        foreach (is_array($registrar['publicIds'] ?? null) ? $registrar['publicIds'] : [] as $id) {
            if (is_array($id) && is_scalar($id['identifier'] ?? null) && (string) $id['identifier'] !== '') {
                return 'IANA #'.$id['identifier'];
            }
        }

        return null;
    }

    /**
     * The registrar's own RDAP copy of the domain, which a thin registry links to.
     *
     * @param  string  $self  the URL this record came from, which is never its own registrar's copy
     */
    public function registrarLink(string $self): ?string
    {
        foreach ([...$this->list('links'), ...array_filter(is_array($this->registrarEntity()['links'] ?? null) ? $this->registrarEntity()['links'] : [], 'is_array')] as $link) {
            $href = $link['href'] ?? null;
            if (! is_string($href) || $href === $self || ($link['rel'] ?? null) !== 'related') {
                continue;
            }
            if (str_contains((string) ($link['type'] ?? ''), 'rdap') || str_contains($href, '/domain/')) {
                return $href;
            }
        }

        return null;
    }

    /** @return array<mixed>|null */
    private function registrarEntity(): ?array
    {
        foreach ($this->list('entities') as $entity) {
            if (in_array('registrar', is_array($entity['roles'] ?? null) ? $entity['roles'] : [], true)) {
                return $entity;
            }
        }

        return null;
    }

    /** @return list<array<mixed>> */
    private function list(string $key): array
    {
        $value = $this->json[$key] ?? [];

        return is_array($value) ? array_values(array_filter($value, 'is_array')) : [];
    }
}
