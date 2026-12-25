<?php

namespace App\Services\Checks\Mail;

/** One open SMTP connection, read and written a command at a time. */
interface SmtpSession
{
    /** The server's next reply; null when it closed the connection or did not answer in time. */
    public function read(): ?SmtpReply;

    /** Sends one command line, without its line ending. */
    public function send(string $command): void;

    /**
     * Starts TLS presenting $host as the server name, with a handshake that verifies nothing.
     *
     * @return SmtpCertificate|null the certificate the server presented, with whether it is publicly trusted when that can be checked; null when
     *                              the handshake failed
     */
    public function startTls(string $host): ?SmtpCertificate;

    public function close(): void;
}
