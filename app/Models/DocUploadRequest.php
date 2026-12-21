<?php

namespace App\Models;

use App\Audit\Audited;
use App\Models\Concerns\HasPublicId;
use App\Support\LinkToken;
use App\Tenancy\Concerns\BelongsToOrganization;
use App\Tenancy\OrganizationScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Str;

/**
 * A person's one hour link to upload a document whose images fill the placeholders in the pages it names.
 * Made by App\Docs\RequestDocumentUpload. The link is a LinkToken bound to the
 * person and, through a secret, to this row, which keeps only the secret's hash. Waiting, then done or expired. Once
 * done, `result` holds what App\Docs\FillDocumentImages filled and what it could not.
 */
class DocUploadRequest extends Model
{
    use Audited;
    use BelongsToOrganization;
    use HasPublicId;

    public const PUBLIC_ID_PREFIX = 'upr';

    public const LIFETIME_MINUTES = 60;

    /** Open requests a person may hold at once. */
    public const MAX_OPEN = 10;

    protected array $auditExcept = ['secret_hash'];

    protected $fillable = [];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'completed_at' => 'datetime', 'result' => 'array'];
    }

    /**
     * The pages it fills, in the order they were named. They are in the request's client by construction, so the
     * client being worked in does not hide them.
     *
     * @return BelongsToMany<DocPage, $this>
     */
    public function pages(): BelongsToMany
    {
        return $this->belongsToMany(DocPage::class, 'doc_upload_request_pages')->withPivot('position')->orderByPivot('position')
            ->withoutGlobalScope(OrganizationScope::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** waiting, done or expired. */
    public function status(): string
    {
        return match (true) {
            $this->completed_at !== null => 'done',
            $this->expires_at->isPast() => 'expired',
            default => 'waiting',
        };
    }

    public function scopeOpen(Builder $query): void
    {
        $query->whereNull('completed_at')->where('expires_at', '>', now());
    }

    public static function hashSecret(string $secret): string
    {
        return hash('sha256', $secret);
    }

    /**
     * The request a link names, when the link is genuine, unaltered, for $signedIn (same person, same email) and in the
     * current company; null otherwise. After the hour it is null too, unless $evenExpired, which the link page uses to
     * say the link expired rather than that it is not theirs.
     */
    public static function fromToken(string $token, User $signedIn, bool $evenExpired = false): ?self
    {
        $claim = LinkToken::read(LinkToken::DOC_UPLOAD, $token, $evenExpired);
        if ($claim === null || $claim['secret'] === null || $claim['public_id'] !== $signedIn->public_id || $claim['email'] !== Str::lower($signedIn->email)) {
            return null;
        }

        return static::withoutGlobalScope(OrganizationScope::class)
            ->where('secret_hash', self::hashSecret($claim['secret']))
            ->where('user_id', $signedIn->getKey())
            ->first();
    }
}
