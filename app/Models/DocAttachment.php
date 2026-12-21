<?php

namespace App\Models;

use App\Audit\Audited;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A file or image uploaded into a documentation page, kept on the private `attachments` disk. */
class DocAttachment extends Model
{
    use Audited;
    use BelongsToOrganization;
    use HasPublicId;

    public const PUBLIC_ID_PREFIX = 'att';

    /** What may be uploaded: images and PDFs. SVG is left out because it can carry script. */
    public const TYPES = ['image/png', 'image/jpeg', 'image/gif', 'image/webp', 'application/pdf'];

    public const MAX_KB = 10240;

    protected array $auditExcept = ['path'];

    protected $fillable = [];

    public function isImage(): bool
    {
        return str_starts_with($this->mime_type, 'image/');
    }

    /** @return BelongsTo<User, $this> */
    public function uploadedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by_user_id');
    }

    /** @return BelongsTo<ApiToken, $this> the company API token that uploaded it, when no user did */
    public function uploadedByToken(): BelongsTo
    {
        return $this->belongsTo(ApiToken::class, 'uploaded_by_api_token_id');
    }
}
