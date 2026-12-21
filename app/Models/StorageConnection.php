<?php

namespace App\Models;

use App\Audit\Audited;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/** A company's own S3 compatible bucket for uploads. The keys never leave the server or the log. */
class StorageConnection extends Model
{
    use Audited;
    use BelongsToTenant;
    use HasPublicId;

    public const PUBLIC_ID_PREFIX = 'stc';

    protected $fillable = ['provider', 'endpoint', 'region', 'bucket', 'prefix', 'path_style', 'access_key', 'secret_key', 'is_enabled'];

    protected $hidden = ['access_key', 'secret_key'];

    protected function casts(): array
    {
        return [
            'access_key' => 'encrypted',
            'secret_key' => 'encrypted',
            'path_style' => 'boolean',
            'is_enabled' => 'boolean',
            'verified_at' => 'datetime',
        ];
    }

    /**
     * Laravel disk configuration for this bucket. Redirects are never followed, so no request goes past the endpoint
     * that was checked.
     *
     * @param  list<string>  $pins  CURLOPT_RESOLVE entries that hold each host to the address checked
     * @return array<string, mixed>
     */
    public function diskConfig(array $pins = []): array
    {
        return [
            'driver' => 's3',
            'key' => $this->access_key,
            'secret' => $this->secret_key,
            'region' => $this->region ?: 'auto',
            'bucket' => $this->bucket,
            'endpoint' => $this->endpoint,
            'use_path_style_endpoint' => $this->path_style,
            'root' => trim((string) $this->prefix, '/') ?: null,
            'throw' => true,
            'report' => false,
            'http' => ['allow_redirects' => false, 'connect_timeout' => 5, 'timeout' => 30] + ($pins === [] ? [] : ['curl' => [CURLOPT_RESOLVE => $pins]]),
        ];
    }
}
