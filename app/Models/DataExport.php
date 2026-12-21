<?php

namespace App\Models;

use App\Audit\Audited;
use App\Mail\MailSwitch;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A company's records as a download (App\Exports\CompanyExport): asked for by an Admin, built in the background,
 * emailed as a link (or shown on the export page with mail off), deleted when it expires. One a week, and never while
 * one is waiting or ready.
 */
class DataExport extends Model
{
    use Audited;
    use BelongsToTenant;
    use HasPublicId;

    public const PUBLIC_ID_PREFIX = 'exp';

    /** How often a company can ask for one. */
    public const EVERY_DAYS = 7;

    /** How long a finished export can be downloaded. */
    public const KEEP_DAYS = 7;

    protected $attributes = ['status' => 'pending', 'include_files' => false, 'leave_out_former' => false];

    protected function casts(): array
    {
        return ['include_files' => 'boolean', 'leave_out_former' => 'boolean', 'completed_at' => 'datetime', 'expires_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by_user_id');
    }

    public function isReady(): bool
    {
        return $this->status === 'ready' && $this->expires_at?->isFuture();
    }

    /**
     * Why the company cannot ask for another now, or null when it can: one is still being built or ready to
     * download, or the last one was asked for less than a week ago.
     */
    public static function refusal(): ?string
    {
        $latest = self::latest('id')->first();

        return match (true) {
            $latest === null => null,
            $latest->status === 'pending' => 'An export is being prepared. '.(MailSwitch::on() ? 'We will email you when it is ready.' : 'It shows on the export page when it is ready.'),
            $latest->isReady() => 'An export is ready to download until '.$latest->expires_at->local()->toFormattedDateString().'.',
            $latest->created_at->gt(now()->subDays(self::EVERY_DAYS)) => 'You can ask for another export on '.$latest->created_at->addDays(self::EVERY_DAYS)->local()->toFormattedDateString().'.',
            default => null,
        };
    }
}
