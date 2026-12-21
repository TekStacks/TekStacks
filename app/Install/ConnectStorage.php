<?php

namespace App\Install;

use App\Audit\Audit;
use App\Support\EnvFile;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Checks no permission: the install token gate is what lets anyone reach it, so every route to it sits behind
 * EnsureInstallUnlocked.
 */
class ConnectStorage
{
    public const KEYS = [
        'FILES_DISK',
        'AWS_ENDPOINT',
        'AWS_BUCKET_REGION',
        'AWS_BUCKET',
        'AWS_ACCESS_KEY_ID',
        'AWS_SECRET_ACCESS_KEY',
        'AWS_USE_PATH_STYLE_ENDPOINT',
    ];

    public function __construct(private readonly StorageProbe $probe) {}

    /**
     * @param  array<string, mixed>  $input  endpoint, region, bucket, key, secret and path_style, as the form posts them
     *
     * @throws ValidationException When a field is missing or malformed.
     * @throws InstallStepFailed When the bucket fails its check. Nothing is written to .env.
     */
    public function __invoke(array $input): void
    {
        $settings = $this->validate($input);
        $endpoint = ($settings['endpoint'] ?? '') === '' ? null : rtrim($settings['endpoint'], '/');
        $pathStyle = ($settings['path_style'] ?? '0') === '1';

        if ($endpoint !== null && $this->refusesEndpoint($endpoint, $settings['bucket'], $pathStyle)) {
            throw new InstallStepFailed('TekStacks does not connect to link-local or cloud metadata addresses, such as 169.254.169.254. Enter your store\'s own address.');
        }

        $env = $this->writableEnv();
        $this->probe->check(array_filter([
            'driver' => 's3',
            'key' => $settings['key'],
            'secret' => $settings['secret'],
            'region' => $settings['region'],
            'bucket' => $settings['bucket'],
            'endpoint' => $endpoint,
            'use_path_style_endpoint' => $pathStyle,
            'visibility' => 'private',
        ], fn (mixed $value) => $value !== null));

        $this->write($env, [
            'FILES_DISK' => 's3',
            'AWS_ENDPOINT' => $endpoint,
            'AWS_BUCKET_REGION' => $settings['region'],
            'AWS_BUCKET' => $settings['bucket'],
            'AWS_ACCESS_KEY_ID' => $settings['key'],
            'AWS_SECRET_ACCESS_KEY' => $settings['secret'],
            'AWS_USE_PATH_STYLE_ENDPOINT' => $pathStyle ? 'true' : 'false',
        ]);

        Audit::record('install', 'storage_connected', null, [
            'endpoint' => $endpoint,
            'region' => $settings['region'],
            'bucket' => $settings['bucket'],
            'path_style' => $pathStyle,
        ]);
    }

    /** @throws InstallStepFailed When .env cannot be written. */
    public function local(): void
    {
        $this->write($this->writableEnv(), ['FILES_DISK' => 'local']);

        Audit::record('install', 'storage_local');
    }

    /**
     * Without path style, the client sends each request to bucket.host, a name the self-hoster also controls, so that
     * name is checked too.
     */
    private function refusesEndpoint(string $endpoint, string $bucket, bool $pathStyle): bool
    {
        $host = trim((string) parse_url($endpoint, PHP_URL_HOST), '[]');
        if (ProbeHostGuard::refuses($host)) {
            return true;
        }

        return ! $pathStyle && filter_var($host, FILTER_VALIDATE_IP) === false && ProbeHostGuard::refuses("{$bucket}.{$host}");
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{endpoint: string|null, region: string, bucket: string, key: string, secret: string, path_style: string|null}
     */
    private function validate(array $input): array
    {
        $secret = ['required', 'string', 'max:255', 'not_regex:/[\x00-\x1F\x7F]/'];

        return Validator::make($input, [
            'endpoint' => ['nullable', 'string', 'max:255', 'url:http,https'],
            'region' => ['required', 'string', 'max:64', 'regex:/\A[A-Za-z0-9_-]+\z/'],
            // S3's bucket naming rules: nothing that could change the request's host or path.
            'bucket' => ['required', 'string', 'regex:/\A[a-z0-9][a-z0-9.-]{1,61}[a-z0-9]\z/'],
            'key' => $secret,
            'secret' => $secret,
            'path_style' => ['nullable', 'in:0,1'],
        ], [
            'endpoint.url' => 'Enter an http or https address.',
            'region.regex' => 'Enter a region such as us-east-1.',
            'bucket.regex' => 'Enter a bucket name: 3 to 63 lowercase letters, digits, dots and hyphens.',
            'key.not_regex' => 'The access key cannot hold control characters.',
            'secret.not_regex' => 'The secret key cannot hold control characters.',
        ], [
            'key' => 'access key',
            'secret' => 'secret key',
        ])->validate();
    }

    /** @throws InstallStepFailed When the web server cannot write .env. */
    private function writableEnv(): EnvFile
    {
        $env = new EnvFile(self::KEYS);
        if (! (is_file($env->path()) ? is_writable($env->path()) : is_writable(dirname($env->path())))) {
            throw new InstallStepFailed('The web server cannot write '.$env->path().', where the installer saves where files go. Let it write that file, then try again.');
        }

        return $env;
    }

    /**
     * Also tells this request's installer the disk the next boot reads, so the step counts as done.
     *
     * @param  array<string, string|null>  $values
     */
    private function write(EnvFile $env, array $values): void
    {
        try {
            $env->write($values);
        } catch (RuntimeException $e) {
            throw new InstallStepFailed('The file storage settings could not be saved: '.$e->getMessage().' Fix that, then try again.');
        }

        config(['filesystems.files_disk' => $values['FILES_DISK']]);
    }
}
