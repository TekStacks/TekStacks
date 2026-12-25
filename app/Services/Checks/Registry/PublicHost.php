<?php

namespace App\Services\Checks\Registry;

use App\Files\HostResolver;
use App\Support\PublicAddress;

/**
 * The address to connect to for a host named by IANA, a registry or a registrar. A host is refused when it is not a
 * host name or address, has no IPv4 address, or any of its addresses is private or reserved, so a record that points a
 * lookup at the server's own network gets no connection.
 */
final class PublicHost
{
    private const HOST = '/^[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?(\.[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?)+$/';

    public function __construct(private readonly HostResolver $resolver) {}

    /**
     * @throws RefusedHost when the host is not a host name or address, has no IPv4 address, or any of its addresses is
     *                     private or reserved
     */
    public function address(string $host): string
    {
        $name = strtolower(rtrim(trim($host, " []\t\n"), '.'));
        $literal = filter_var($name, FILTER_VALIDATE_IP) !== false;
        if (! $literal && (strlen($name) > 253 || ! preg_match(self::HOST, $name))) {
            throw new RefusedHost($host);
        }

        $addresses = $this->resolver->addresses($name);
        if ($addresses === [] || array_filter($addresses, fn (string $ip) => ! PublicAddress::isPublicIp($ip)) !== []) {
            throw new RefusedHost($host);
        }

        foreach ($addresses as $address) {
            if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
                return $address;
            }
        }

        throw new RefusedHost($host);
    }
}
