<?php

namespace App\Http\Controllers\Webhooks;

use App\Mail\Ses\SesEventProcessor;
use App\Mail\Ses\SnsMessageVerifier;
use Aws\Sns\Exception\InvalidSnsMessageException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * SES events (bounces, complaints, deliveries) arriving through SNS. Two
 * checks: the secret in the URL (404 when wrong, so the path is not
 * advertised) and AWS's signature on the message (403). A genuine message
 * always gets a 200, so SNS does not retry it forever.
 */
class SesWebhookController
{
    public function __invoke(Request $request, string $secret, SnsMessageVerifier $verifier, SesEventProcessor $processor): JsonResponse
    {
        $expected = (string) config('services.ses.webhook_secret');
        abort_unless($expected !== '' && hash_equals($expected, $secret), 404);

        $payload = json_decode($request->getContent(), true);

        if (! is_array($payload) || ! isset($payload['Type'])) {
            return response()->json(['error' => 'malformed payload'], 422);
        }

        try {
            $message = $verifier->verify($payload);
        } catch (\InvalidArgumentException) {
            return response()->json(['error' => 'malformed payload'], 422);   // fields SNS always sends are missing
        } catch (InvalidSnsMessageException $e) {
            Log::warning('SES webhook: SNS signature invalid', ['error' => $e->getMessage()]);

            return response()->json(['error' => 'invalid signature'], 403);
        }

        // A validly signed message from someone else's topic is still not ours.
        $topic = (string) config('services.ses.topic_arn');
        if ($topic !== '' && ($message['TopicArn'] ?? null) !== $topic) {
            Log::warning('SES webhook: message from another topic refused', ['topic' => $message['TopicArn'] ?? null]);

            return response()->json(['error' => 'unknown topic'], 403);
        }

        if ($message['Type'] === 'SubscriptionConfirmation') {
            $verifier->confirmSubscription((string) $message['SubscribeURL']);
        } elseif ($message['Type'] === 'Notification') {
            $event = json_decode((string) $message['Message'], true);

            if (is_array($event)) {
                return response()->json(['ok' => true, 'suppressed' => $processor->process($event)]);
            }

            Log::warning('SES webhook: notification body is not JSON', ['topic' => $message['TopicArn'] ?? null]);
        } else {
            Log::info('SES webhook: '.$message['Type'], ['topic' => $message['TopicArn'] ?? null]);
        }

        return response()->json(['ok' => true]);
    }
}
