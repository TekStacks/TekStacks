<?php

namespace App\Services\Checks\Mail;

use App\Services\Checks\CheckFailed;
use App\Support\PublicAddress;

/**
 * Connects to port 25 over a non-blocking socket, letting other SMTP tests run while it waits. A private or reserved
 * address is refused before anything is sent. The whole conversation with one server, TLS handshake included, must
 * finish within the timeout.
 */
class StreamSmtpProbe implements SmtpProbe
{
    public function __construct(private readonly float $timeoutSeconds = 15.0) {}

    public function connect(string $address): SmtpSession
    {
        if (! PublicAddress::isPublicIp($address)) {
            throw new CheckFailed('Connection refused', "{$address} is not a public address");
        }

        $target = str_contains($address, ':') ? "tcp://[{$address}]:25" : "tcp://{$address}:25";
        // The handshake verifies nothing, so a bad certificate can still be read and shown; its chain is captured for the trust check.
        $context = stream_context_create(['ssl' => ['verify_peer' => false, 'verify_peer_name' => false, 'allow_self_signed' => true, 'capture_peer_cert' => true, 'capture_peer_cert_chain' => true]]);
        $deadline = microtime(true) + $this->timeoutSeconds;
        $stream = @stream_socket_client($target, $errno, $error, $this->timeoutSeconds, STREAM_CLIENT_CONNECT | STREAM_CLIENT_ASYNC_CONNECT, $context);
        if ($stream === false) {
            throw new CheckFailed('Connection failed', trim("{$error} ({$errno})"));
        }

        stream_set_blocking($stream, false);
        $session = new StreamSmtpSession($stream, $deadline);
        if (! $session->connected()) {
            $session->close();

            throw new CheckFailed('Connection failed', microtime(true) >= $deadline ? 'Connection timed out (110)' : 'Connection failed before it opened');
        }

        return $session;
    }
}
