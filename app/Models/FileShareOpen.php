<?php

namespace App\Models;

use App\Audit\Audited;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One open of a share link: when, from what IP and browser, and whether it was viewed or downloaded. */
class FileShareOpen extends Model
{
    use Audited;
    use BelongsToTenant;
    use HasPublicId;

    public const PUBLIC_ID_PREFIX = 'opn';

    public const UPDATED_AT = null;

    /** Each open is logged by the share controller as file.share_opened, with the file's name. */
    protected array $auditExcept = ['public_id', 'tenant_id', 'file_share_id', 'how', 'ip', 'user_agent'];

    protected $fillable = [];

    /** @return BelongsTo<FileShare, $this> */
    public function share(): BelongsTo
    {
        return $this->belongsTo(FileShare::class, 'file_share_id');
    }

    /** "Chrome on Windows" from the user agent, or the start of it. */
    public function browser(): string
    {
        $ua = (string) $this->user_agent;
        $browser = collect(['Edg/' => 'Edge', 'OPR/' => 'Opera', 'Firefox/' => 'Firefox', 'Chrome/' => 'Chrome', 'Safari/' => 'Safari', 'curl/' => 'curl', 'Wget/' => 'Wget', 'PowerShell/' => 'PowerShell'])
            ->first(fn ($name, $needle) => str_contains($ua, $needle));
        $system = collect(['Windows' => 'Windows', 'Mac OS X' => 'macOS', 'iPhone' => 'iPhone', 'iPad' => 'iPad', 'Android' => 'Android', 'Linux' => 'Linux'])
            ->first(fn ($name, $needle) => str_contains($ua, $needle));

        return $browser ? $browser.($system ? ' on '.$system : '') : (str($ua)->limit(40)->toString() ?: 'Unknown');
    }
}
