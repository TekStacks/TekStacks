<?php

namespace App\Files;

/**
 * The storage services a company can connect for uploads, each with the few details it needs. The endpoint, region
 * and address style are worked out here, so a person only copies what the service shows them. Custom takes them all.
 */
class StorageProviders
{
    public const CUSTOM = 'custom';

    /** @return array<string, array{name: string, blurb: string}> */
    public static function all(): array
    {
        return [
            'aws' => ['name' => 'Amazon S3', 'blurb' => 'The original, in any AWS region.'],
            'r2' => ['name' => 'Cloudflare R2', 'blurb' => 'No charge to download files.'],
            'b2' => ['name' => 'Backblaze B2', 'blurb' => 'Low cost storage, S3 compatible.'],
            'wasabi' => ['name' => 'Wasabi', 'blurb' => 'Flat price storage, no download fees.'],
            'spaces' => ['name' => 'DigitalOcean Spaces', 'blurb' => 'Storage beside your DigitalOcean servers.'],
            'hetzner' => ['name' => 'Hetzner Object Storage', 'blurb' => 'Low cost storage in Germany and Finland.'],
            'ovh' => ['name' => 'OVHcloud Object Storage', 'blurb' => 'Regions in Canada, Europe and Asia Pacific.'],
            self::CUSTOM => ['name' => 'Another S3 compatible service', 'blurb' => 'MinIO, your own servers, or anything else that speaks S3.'],
        ];
    }

    public static function exists(?string $provider): bool
    {
        return $provider !== null && array_key_exists($provider, self::all());
    }

    public static function name(string $provider): string
    {
        return self::all()[$provider]['name'] ?? self::all()[self::CUSTOM]['name'];
    }

    /** @return array<string, string> region code => label, for the services that pick from a list */
    public static function regions(string $provider): array
    {
        return match ($provider) {
            'aws' => ['us-east-1' => 'US East (N. Virginia) us-east-1', 'us-east-2' => 'US East (Ohio) us-east-2', 'us-west-1' => 'US West (N. California) us-west-1',
                'us-west-2' => 'US West (Oregon) us-west-2', 'ca-central-1' => 'Canada (Central) ca-central-1', 'eu-west-1' => 'Europe (Ireland) eu-west-1',
                'eu-west-2' => 'Europe (London) eu-west-2', 'eu-central-1' => 'Europe (Frankfurt) eu-central-1', 'ap-southeast-2' => 'Asia Pacific (Sydney) ap-southeast-2'],
            'wasabi' => ['us-east-1' => 'US East 1 (N. Virginia)', 'us-east-2' => 'US East 2 (N. Virginia)', 'us-central-1' => 'US Central 1 (Texas)',
                'us-west-1' => 'US West 1 (Oregon)', 'ca-central-1' => 'CA Central 1 (Toronto)', 'eu-central-1' => 'EU Central 1 (Amsterdam)',
                'eu-west-1' => 'EU West 1 (London)', 'ap-southeast-2' => 'AP Southeast 2 (Sydney)'],
            'spaces' => ['nyc3' => 'New York (nyc3)', 'sfo3' => 'San Francisco (sfo3)', 'tor1' => 'Toronto (tor1)', 'ams3' => 'Amsterdam (ams3)',
                'fra1' => 'Frankfurt (fra1)', 'lon1' => 'London (lon1)', 'sgp1' => 'Singapore (sgp1)', 'syd1' => 'Sydney (syd1)'],
            // https://docs.hetzner.com/storage/object-storage/overview/ (2026-10-11)
            'hetzner' => ['fsn1' => 'Falkenstein (fsn1)', 'nbg1' => 'Nuremberg (nbg1)', 'hel1' => 'Helsinki (hel1)'],
            // https://docs.ovhcloud.com/en/guides/storage-and-backup/object-storage/s3-location (2026-10-11)
            'ovh' => ['bhs' => 'Beauharnois, Canada (bhs)', 'ca-east-tor' => 'Toronto, Canada (ca-east-tor)', 'gra' => 'Gravelines (gra)', 'rbx' => 'Roubaix (rbx)',
                'sbg' => 'Strasbourg (sbg)', 'eu-west-par' => 'Paris (eu-west-par)', 'eu-south-mil' => 'Milan (eu-south-mil)', 'de' => 'Frankfurt (de)', 'uk' => 'London (uk)',
                'waw' => 'Warsaw (waw)', 'sgp' => 'Singapore (sgp)', 'ap-southeast-syd' => 'Sydney (ap-southeast-syd)', 'ap-south-mum' => 'Mumbai (ap-south-mum)'],
            default => [],
        };
    }

    /**
     * The connection's endpoint, region and address style from what the setup page asked for.
     *
     * @param  array<string, mixed>  $input  region, account_id, or for custom endpoint, region and path_style
     * @return array{endpoint: string, region: string, path_style: bool}
     */
    public static function resolve(string $provider, array $input): array
    {
        $region = trim((string) ($input['region'] ?? ''));

        return match ($provider) {
            'aws' => ['endpoint' => "https://s3.{$region}.amazonaws.com", 'region' => $region, 'path_style' => false],
            'r2' => ['endpoint' => 'https://'.strtolower(trim((string) $input['account_id'])).'.r2.cloudflarestorage.com', 'region' => 'auto', 'path_style' => false],
            'b2' => ['endpoint' => 'https://s3.'.strtolower($region).'.backblazeb2.com', 'region' => strtolower($region), 'path_style' => false],
            'wasabi' => ['endpoint' => "https://s3.{$region}.wasabisys.com", 'region' => $region, 'path_style' => false],
            // Spaces signs as us-east-1 whatever the datacenter; the endpoint picks the datacenter.
            'spaces' => ['endpoint' => "https://{$region}.digitaloceanspaces.com", 'region' => 'us-east-1', 'path_style' => false],
            'hetzner' => ['endpoint' => "https://{$region}.your-objectstorage.com", 'region' => $region, 'path_style' => false],
            'ovh' => ['endpoint' => "https://s3.{$region}.io.cloud.ovh.net", 'region' => $region, 'path_style' => false],
            default => ['endpoint' => rtrim(trim((string) $input['endpoint']), '/'), 'region' => $region ?: 'auto', 'path_style' => (bool) ($input['path_style'] ?? false)],
        };
    }

    /** The setup page's own fields back from a saved connection, so editing shows what was entered. */
    public static function inputFor(string $provider, string $endpoint, string $region, bool $pathStyle): array
    {
        $host = (string) parse_url($endpoint, PHP_URL_HOST);

        return match ($provider) {
            'r2' => ['account_id' => strstr($host, '.', true) ?: ''],
            'spaces' => ['region' => strstr($host, '.', true) ?: ''],
            'aws', 'b2', 'wasabi', 'hetzner', 'ovh' => ['region' => $region],
            default => ['endpoint' => $endpoint, 'region' => $region, 'path_style' => $pathStyle],
        };
    }

    /**
     * The "Need help setting up?" steps. Services rename their screens now and then, so steps name what to do and
     * where, and the connection check is what proves it worked.
     *
     * @return list<string>
     */
    public static function guide(string $provider): array
    {
        return match ($provider) {
            'aws' => [
                'In the AWS console, open S3 and choose Create bucket. Pick the region nearest your team, leave Block all public access on, and turn on Bucket Versioning so a deleted or overwritten file can be recovered.',
                'Open IAM and create a user just for TekStacks, without console access.',
                'Give that user an inline policy that allows only this bucket, like the one below.',
                'On the user\'s Security credentials tab, create an access key for an application running outside AWS. Copy the access key ID and the secret access key; the secret is shown only once.',
                'Enter the bucket name, its region and both keys above, then click Check and save.',
            ],
            'r2' => [
                'In the Cloudflare dashboard, open R2 Object Storage and create a bucket. Leave public access off.',
                'Copy your Account ID from the R2 overview page. It is 32 letters and numbers.',
                'Choose Manage API tokens, then create an API token with Object Read and Write permission, applied to this bucket only.',
                'Copy the Access Key ID and Secret Access Key it shows; the secret is shown only once.',
                'Enter the bucket name, Account ID and both keys above, then click Check and save.',
            ],
            'b2' => [
                'In Backblaze, open Buckets and create a bucket with Files in Bucket set to Private.',
                'The bucket\'s details show its Endpoint, such as s3.us-west-004.backblazeb2.com. The region is the middle part: us-west-004.',
                'Open Application Keys and add a new key. Allow access to this bucket only, with Read and Write.',
                'Copy the keyID and applicationKey it shows; the applicationKey is shown only once. The account\'s master key will not work with the S3 connection.',
                'Enter the bucket name, region and both keys above, then click Check and save.',
            ],
            'wasabi' => [
                'In the Wasabi console, create a bucket in the region you want. Buckets are private unless you change it.',
                'Under Policies, create a policy that allows only this bucket, like the one below.',
                'Under Users, create a user for TekStacks with programmatic (API) access, attach that policy, and copy its access key and secret key.',
                'Enter the bucket name, its region and both keys above, then click Check and save.',
            ],
            'spaces' => [
                'In DigitalOcean, open Spaces Object Storage and create a bucket (a Space) in the datacenter you want, with file listing restricted.',
                'Open API, then Spaces Keys, and generate a new key. If it offers limited access, limit it to this Space with read, write and delete.',
                'Copy the access key and secret key; the secret is shown only once.',
                'Enter the Space name, its datacenter and both keys above, then click Check and save.',
            ],
            'hetzner' => [
                'In the Hetzner Console, open a project and choose Object Storage, then create a bucket in the location you want, kept private.',
                'Under Security, choose S3 credentials and generate a new pair. Copy the access key and secret key; the secret is shown only once.',
                'S3 credentials reach every bucket in their project, so a project just for TekStacks keeps them away from anything else.',
                'Enter the bucket name, its location and both keys above, then click Check and save.',
            ],
            'ovh' => [
                'In the OVHcloud Control Panel, open Public Cloud, then Object Storage, and create an S3 API bucket in the region you want, kept private.',
                'Create an Object Storage user for TekStacks with read and write access, and copy its S3 access key and secret key.',
                'Enter the bucket name, its region and both keys above, then click Check and save.',
            ],
            default => [
                'Endpoint: the address of the service\'s S3 API, starting https://, without the bucket name in it. TekStacks must be able to reach it over the internet.',
                'Region: whatever the service calls the bucket\'s region. If it has none, auto or us-east-1 usually works.',
                'Path style addresses: turn on for MinIO, Ceph and services that do not support bucket names in the host name. Leave off otherwise.',
                'The key needs to list, read, write and delete in this bucket, and nothing more.',
                'Keep the bucket private. TekStacks hands out every file itself after checking who is asking.',
            ],
        };
    }

    /** A bucket-only access policy for the services that use IAM style policies, or null. */
    public static function policy(string $provider, ?string $bucket): ?string
    {
        if (! in_array($provider, ['aws', 'wasabi', self::CUSTOM], true)) {
            return null;
        }

        $bucket = trim((string) $bucket) ?: 'your-bucket';

        return json_encode(['Version' => '2012-10-17', 'Statement' => [
            ['Effect' => 'Allow', 'Action' => 's3:ListBucket', 'Resource' => "arn:aws:s3:::{$bucket}"],
            ['Effect' => 'Allow', 'Action' => ['s3:GetObject', 's3:PutObject', 's3:DeleteObject'], 'Resource' => "arn:aws:s3:::{$bucket}/*"],
        ]], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    }
}
