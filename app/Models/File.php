<?php

namespace App\Models;

use App\Audit\Audited;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An uploaded file or a snippet, per client. Written through
 * App\Files\SaveFile so every save is a version. Archived, never deleted.
 */
class File extends Model
{
    use Audited;
    use BelongsToOrganization;
    use HasPublicId;

    public const PUBLIC_ID_PREFIX = 'fil';

    public const UPLOAD = 'upload';

    public const SNIPPET = 'snippet';

    /** Text that opens in the code editor: at most this many bytes. */
    public const EDITABLE_BYTES = 1024 * 1024;

    private const TEXT_EXTENSIONS = ['txt', 'md', 'ps1', 'psm1', 'psd1', 'sh', 'bash', 'zsh', 'bat', 'cmd', 'py', 'rb', 'pl', 'php', 'js', 'ts', 'json', 'yml', 'yaml',
        'xml', 'ini', 'conf', 'cfg', 'toml', 'csv', 'log', 'sql', 'reg', 'vbs', 'html', 'css', 'env', 'tf', 'hcl'];

    protected $fillable = ['name', 'description'];

    /** Deletion is logged by App\Files\DeleteFile with its own details. */
    protected array $auditExcept = ['content_deleted_at', 'content_deleted_by_user_id', 'current_version_id'];

    protected function casts(): array
    {
        return ['archived_at' => 'datetime', 'content_deleted_at' => 'datetime', 'size' => 'integer'];
    }

    public function isDeleted(): bool
    {
        return $this->content_deleted_at !== null;
    }

    /** @return BelongsTo<User, $this> */
    public function deletedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'content_deleted_by_user_id');
    }

    /** @return BelongsTo<FileVersion, $this> */
    public function currentVersion(): BelongsTo
    {
        return $this->belongsTo(FileVersion::class, 'current_version_id');
    }

    /** @return HasMany<FileVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(FileVersion::class)->orderByDesc('id');
    }

    /** @return HasMany<FileShare, $this> */
    public function shares(): HasMany
    {
        return $this->hasMany(FileShare::class)->orderByDesc('id');
    }

    /** @return BelongsTo<User, $this> */
    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function scopeActive(Builder $query): void
    {
        $query->whereNull('archived_at');
    }

    public function isSnippet(): bool
    {
        return $this->kind === self::SNIPPET;
    }

    /** Images the app shows in the page (FileImageController), with a thumbnail made on upload. */
    public const IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

    public function isImage(): bool
    {
        return ! $this->isSnippet() && in_array($this->mime_type, self::IMAGE_TYPES, true) && $this->content_deleted_at === null;
    }

    /** An upload small enough and textual enough to open in the code editor, and to show in the page. */
    public function isEditableText(): bool
    {
        return $this->size <= self::EDITABLE_BYTES && $this->isText();
    }

    /** Text, whatever its size: past EDITABLE_BYTES the page says why it shows no preview and no Edit. */
    public function isText(): bool
    {
        if ($this->isSnippet()) {
            return false;
        }

        return str_starts_with((string) $this->mime_type, 'text/')
            || in_array($this->mime_type, ['application/json', 'application/xml', 'application/x-sh', 'application/x-powershell', 'application/javascript', 'application/x-yaml'], true)
            || in_array(strtolower(pathinfo($this->name, PATHINFO_EXTENSION)), self::TEXT_EXTENSIONS, true);
    }
}
