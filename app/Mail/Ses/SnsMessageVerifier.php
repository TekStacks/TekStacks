<?php

namespace App\Mail\Ses;

use App\Support\OutboundFailure;
use Aws\Sns\Exception\InvalidSnsMessageException;
use Aws\Sns\Message;
use Aws\Sns\MessageValidator;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Proves an SNS message was signed by AWS, and confirms a new subscription.
 * Behind its own class so tests can swap in a fake: the real validator
 * fetches AWS's signing certificate.
 */
class SnsMessageVerifier
{
    public function __construct(private readonly MessageValidator $validator = new MessageValidator) {}

    /** @throws InvalidSnsMessageException */
    public function verify(array $payload): Message
    {
        $message = new Message($payload);
        $this->validator->validate($message);

        return $message;
    }

    /**
     * Visits the SubscribeURL once, when a topic first sends to us. Only an
     * https URL on sns.{region}.amazonaws.com, with no redirects, so even a
     * signed message cannot point the server anywhere else.
     */
    public function confirmSubscription(string $url): bool
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        if (parse_url($url, PHP_URL_SCHEME) !== 'https' || preg_match('/^sns\.[a-z0-9-]+\.amazonaws\.com$/', $host) !== 1) {
            Log::error('SNS SubscribeURL refused', ['host' => $host]);

            return false;
        }

        try {
            $response = Http::timeout(10)->withOptions(['allow_redirects' => false])->get($url);
        } catch (\Throwable $e) {
            Log::error('SNS subscription confirmation failed', ['host' => $host] + OutboundFailure::cause($e));

            return false;
        }
        if (! $response->successful()) {
            Log::error('SNS subscription confirmation failed', ['host' => $host] + OutboundFailure::cause($response));
        }

        return $response->successful();
    }
}
