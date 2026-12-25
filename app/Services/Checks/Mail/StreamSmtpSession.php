<?php

namespace App\Services\Checks\Mail;

/**
 * One SMTP conversation over a non-blocking socket. Each wait on the server goes through SmtpWait, so other tests run
 * meanwhile, and stops at the deadline the connection was given.
 */
class StreamSmtpSession implements SmtpSession
{
    /** The most lines one reply may run to, so a server cannot keep a read going without end. */
    private const MAX_LINES = 100;

    /** The longest line read, in bytes. */
    private const MAX_LINE = 1024;

    /** What has been read from the server and not yet taken as a line. */
    private string $buffer = '';

    /**
     * @param  resource  $stream  a non-blocking socket, its connection possibly still opening
     * @param  float  $deadline  the Unix time, in seconds, by which the conversation must be over
     */
    public function __construct(private $stream, private readonly float $deadline) {}

    /** Waits for the connection to open; false when it failed or did not open by the deadline. */
    public function connected(): bool
    {
        while (true) {
            [$read, $write, $except] = [null, [$this->stream], null];
            $ready = @stream_select($read, $write, $except, 0);
            if ($ready === false) {
                return false;
            }
            if ($ready > 0) {
                return stream_socket_get_name($this->stream, true) !== false;
            }
            if (! $this->wait()) {
                return false;
            }
        }
    }

    public function read(): ?SmtpReply
    {
        $lines = [];
        while (count($lines) < self::MAX_LINES) {
            $line = $this->line();
            if ($line === null || preg_match('/^\d{3}([ -]|$)/', $line) !== 1) {
                return null;
            }
            $lines[] = $line;
            if (($line[3] ?? ' ') !== '-') {
                return SmtpReply::parse($lines);
            }
        }

        return null;
    }

    public function send(string $command): void
    {
        $data = "{$command}\r\n";
        while ($data !== '' && is_resource($this->stream)) {
            $written = @fwrite($this->stream, $data);
            if ($written === false) {
                return;
            }
            $data = substr($data, $written);
            if ($data !== '' && ! $this->wait()) {
                return;
            }
        }
    }

    public function startTls(string $host): ?SmtpCertificate
    {
        if (! is_resource($this->stream)) {
            return null;
        }

        stream_context_set_option($this->stream, 'ssl', 'peer_name', $host);
        do {
            $result = @stream_socket_enable_crypto($this->stream, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
        } while ($result === 0 && $this->wait());
        if ($result !== true) {
            return null;
        }

        $ssl = stream_context_get_params($this->stream)['options']['ssl'] ?? [];
        $certificate = $ssl['peer_certificate'] ?? null;
        $parsed = $certificate === null ? false : openssl_x509_parse($certificate);

        return $parsed === false ? null : SmtpCertificate::fromX509($parsed, self::trusted($certificate, array_slice($ssl['peer_certificate_chain'] ?? [], 1)));
    }

    /**
     * Whether a server certificate chains, through the intermediates it was sent with, to an authority in the system
     * trust store; null when there is no trust store to check against. The handshake verifies nothing, so a bad
     * certificate can still be read and shown.
     *
     * @param  \OpenSSLCertificate  $certificate
     * @param  list<\OpenSSLCertificate>  $intermediates
     */
    private static function trusted($certificate, array $intermediates): ?bool
    {
        $locations = openssl_get_cert_locations();
        $authorities = array_values(array_filter([$locations['default_cert_file'] ?? null, $locations['default_cert_dir'] ?? null], fn ($path) => is_string($path) && file_exists($path)));
        if ($authorities === []) {
            return null;
        }

        $file = null;
        if ($intermediates !== []) {
            $file = (string) tempnam(sys_get_temp_dir(), 'smtp-chain');
            file_put_contents($file, implode('', array_map(function ($cert) {
                openssl_x509_export($cert, $pem);

                return $pem;
            }, $intermediates)));
        }

        try {
            return @openssl_x509_checkpurpose($certificate, X509_PURPOSE_SSL_SERVER, $authorities, $file) === true;
        } finally {
            if ($file !== null) {
                @unlink($file);
            }
        }
    }

    public function close(): void
    {
        if (is_resource($this->stream)) {
            fclose($this->stream);
        }
    }

    /** The next line from the server without its line ending; null when it closed the connection, sent a line too long or ran out of time. */
    private function line(): ?string
    {
        while (($end = strpos($this->buffer, "\n")) === false) {
            if (strlen($this->buffer) > self::MAX_LINE || ! is_resource($this->stream)) {
                return null;
            }
            $chunk = @fread($this->stream, self::MAX_LINE);
            if ($chunk === false || ($chunk === '' && feof($this->stream))) {
                return null;
            }
            if ($chunk === '') {
                if (! $this->wait()) {
                    return null;
                }

                continue;
            }
            $this->buffer .= $chunk;
        }

        $line = substr($this->buffer, 0, $end);
        $this->buffer = substr($this->buffer, $end + 1);

        return rtrim($line, "\r");
    }

    /** Waits a moment for the server; false once the deadline has passed. */
    private function wait(): bool
    {
        return microtime(true) < $this->deadline && SmtpWait::turn();
    }
}
