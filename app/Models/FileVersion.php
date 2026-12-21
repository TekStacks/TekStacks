<?php

namespace App\Models;

use App\Audit\Audited;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One saved version of a file: a stored blob for uploads, the parts for snippets. Never changed. */
class FileVersion extends Model
{
    use Audited;
    use BelongsToTenant;
    use HasPublicId;

    public const PUBLIC_ID_PREFIX = 'fiv';

    public const UPDATED_AT = null;

    protected array $auditExcept = ['path', 'parts'];

    protected $fillable = [];

    protected function casts(): array
    {
        return ['parts' => 'array', 'size' => 'integer'];
    }

    /** @return BelongsTo<File, $this> */
    public function file(): BelongsTo
    {
        return $this->belongsTo(File::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
