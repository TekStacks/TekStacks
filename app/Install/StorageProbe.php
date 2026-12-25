<?php

namespace App\Install;

use App\Support\OutboundFailure;
use Aws\Exception\AwsException;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class StorageProbe
{
    public const CONNECT_TIMEOUT_SECONDS = 5;

    public const TIMEOUT_SECONDS = 15;

    private const BODY = 'TekStacks storage check';

    /**
     * Writes, reads back and deletes a small file, changing no configuration.
     *
     * @param  array<string, mixed>  $disk  an s3 disk's configuration
     *
     * @throws InstallStepFailed When any of the three fails, with the provider's own error. The secret key is never in it.
     */
    public function check(array $disk): void
    {
        $path = '.tekstacks-check-'.Str::random(12);

        try {
            $storage = $this->build($disk + [
                'throw' => true,
                'retries' => 0,
                'http' => ['connect_timeout' => self::CONNECT_TIMEOUT_SECONDS, 'timeout' => self::TIMEOUT_SECONDS],
            ]);
            $storage->put($path, self::BODY);
            $read = $storage->get($path);
            $storage->delete($path);
        } catch (Throwable $e) {
            OutboundFailure::log('Storage check failed', $e, ['endpoint' => OutboundFailure::redact((string) ($disk['endpoint'] ?? '')), 'bucket' => $disk['bucket']],
                [(string) $disk['secret']]);

            throw new InstallStepFailed("TekStacks could not use the bucket {$disk['bucket']}: ".$this->providerError($e, (string) $disk['secret']).' Check the endpoint, region, bucket and keys, then try again.');
        }

        if ($read !== self::BODY) {
            Log::warning('Storage check failed', ['endpoint' => OutboundFailure::redact((string) ($disk['endpoint'] ?? '')), 'bucket' => $disk['bucket'],
                'error' => 'The bucket accepted a file but returned something different.']);

            throw new InstallStepFailed("The bucket {$disk['bucket']} accepted a file but returned something different. Check that the endpoint is an S3 compatible store.");
        }
    }

    /** @param  array<string, mixed>  $disk */
    protected function build(array $disk): Filesystem
    {
        return Storage::build($disk);
    }

    /**
     * The store's own code and message when it answered (AccessDenied, NoSuchBucket), else the client's reason it
     * could not reach it. Cut short and on one line, since it is whatever the endpoint sent.
     */
    private function providerError(Throwable $e, string $secret): string
    {
        $aws = null;
        for ($cause = $e; $cause !== null; $cause = $cause->getPrevious()) {
            if ($cause instanceof AwsException) {
                $aws = $cause;
                break;
            }
        }

        $message = match (true) {
            $aws === null => $e->getMessage(),
            $aws->getAwsErrorMessage() !== null => $aws->getAwsErrorMessage().($aws->getAwsErrorCode() ? " ({$aws->getAwsErrorCode()})" : ''),
            $aws->getPrevious() !== null => $aws->getPrevious()->getMessage(),
            default => $aws->getMessage(),
        };

        if ($secret !== '') {
            $message = str_replace($secret, '[secret]', $message);
        }

        return Str::limit(trim((string) preg_replace('/\s+/', ' ', $message)), 300);
    }
}
