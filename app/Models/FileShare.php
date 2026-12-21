<?php

namespace App\Models;

use App\Audit\Audited;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A public link to a file: https://{company host}/s/{token}. Looked up by the token's hash; the
 * token itself is kept encrypted so the link can be copied again from the file page. It can expire
 * and be turned off.
 */
class FileShare extends Model
{
    use Audited;
    use BelongsToTenant;
    use HasPublicId;

    public const PUBLIC_ID_PREFIX = 'shr';

    /** Logged by App\Files\ShareLinks and the share controller with readable details instead. */
    protected array $auditExcept = ['public_id', 'tenant_id', 'file_id', 'token_hash', 'token', 'expires_at', 'revoked_at', 'downloads', 'last_used_at', 'created_by_user_id'];

    protected $hidden = ['token', 'token_hash'];

    protected $fillable = [];

    protected function casts(): array
    {
        return ['token' => 'encrypted', 'expires_at' => 'datetime', 'revoked_at' => 'datetime', 'last_used_at' => 'datetime'];
    }

    /** @return HasMany<FileShareOpen, $this> */
    public function opens(): HasMany
    {
        return $this->hasMany(FileShareOpen::class)->orderByDesc('id');
    }

    /** @return BelongsTo<User, $this> */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /** @return BelongsTo<File, $this> */
    public function file(): BelongsTo
    {
        return $this->belongsTo(File::class);
    }

    /** The full link, or null for a link made before tokens were kept. */
    public function url(): ?string
    {
        return $this->token ? $this->tenant->route('files.shared', ['token' => $this->token]) : null;
    }

    public function isLive(): bool
    {
        return $this->revoked_at === null && ($this->expires_at === null || $this->expires_at->isFuture());
    }
}
