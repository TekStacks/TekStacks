<?php

namespace App\Models;

use App\Audit\Audited;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A company's list of steps for a kind of job. Steps are copied into
 * a checklist when it starts, so editing a template never changes one in progress.
 */
class ChecklistTemplate extends Model
{
    use Audited;
    use BelongsToTenant;
    use HasPublicId;

    public const PUBLIC_ID_PREFIX = 'clt';

    public const APPLIES_TO = ['employee' => 'An employee', 'asset' => 'Equipment'];

    /** What an equipment step can do when it is ticked. */
    public const STEP_EFFECTS = ['wipe' => 'Records the drive wipe (asks how)', 'dispose' => 'Ticks itself when the equipment is disposed'];

    /** What every company starts with, to rename, edit, extend or archive. */
    public const DEFAULTS = [
        [
            'name' => 'Computer setup',
            'description' => 'Getting a new or reimaged computer ready to assign or lend.',
            'applies_to' => 'asset',
            'collect_equipment' => false,
            'steps' => [
                ['title' => 'Install operating system updates', 'details' => null],
                ['title' => 'Remove software that came with it and is not needed', 'details' => null],
                ['title' => 'Install endpoint protection', 'details' => null],
                ['title' => 'Join the domain or enroll in device management', 'details' => 'Intune, Jamf or your RMM.'],
                ['title' => 'Turn on disk encryption and record the recovery key', 'details' => 'BitLocker or FileVault. Keep the key in your password manager or directory, not on the computer.'],
                ['title' => 'Install the standard software', 'details' => 'Browser, office suite, PDF reader, and anything the department needs.'],
                ['title' => 'Install the backup agent', 'details' => null],
                ['title' => 'Install the remote support agent', 'details' => null],
                ['title' => 'Set the local administrator account as your policy says', 'details' => 'For example, managed by LAPS.'],
                ['title' => 'Put the asset tag label on it', 'details' => null],
                ['title' => 'Check the serial number and specs in TekStacks', 'details' => null],
                ['title' => 'Sign in as a standard user to test', 'details' => null],
            ],
        ],
        [
            'name' => 'Equipment retirement',
            'description' => 'Taking replaced or broken equipment out of service: data, management, licenses, the drive wipe and disposal.',
            'applies_to' => 'asset',
            'collect_equipment' => false,
            'steps' => [
                ['title' => 'Confirm the replacement is in service and the person has what they need', 'details' => null],
                ['title' => 'Copy off anything that must be kept', 'details' => 'Local files, browser bookmarks, anything not already in OneDrive or on a share.'],
                ['title' => 'Remove it from device management, the RMM and the directory', 'details' => 'Intune or Autopilot, the RMM agent, and its computer object in Entra or Active Directory.'],
                ['title' => 'Free its license seats and remove it from backup and monitoring', 'details' => null],
                ['title' => 'Wipe the drive', 'details' => 'Records when, how and who on the equipment.', 'does' => 'wipe'],
                ['title' => 'Take off the asset label, or mark it to be reused', 'details' => null],
                ['title' => 'Sell, donate, recycle or scrap it', 'details' => 'Ticked when the equipment is disposed.', 'does' => 'dispose'],
            ],
        ],
        [
            'name' => 'Employee onboarding',
            'description' => 'Everything a new employee needs on their first day.',
            'applies_to' => 'employee',
            'collect_equipment' => false,
            'steps' => [
                ['title' => 'Create their account and mailbox', 'details' => null],
                ['title' => 'Assign their licenses', 'details' => null],
                ['title' => 'Add them to their groups and distribution lists', 'details' => null],
                ['title' => 'Set up multifactor authentication', 'details' => null],
                ['title' => 'Set up their computer and assign it to them', 'details' => 'Start a Computer setup checklist on the equipment.'],
                ['title' => 'Set up their phone or extension', 'details' => null],
                ['title' => 'Give access to shared drives and the apps they need', 'details' => null],
                ['title' => 'Issue a badge or keys', 'details' => null],
                ['title' => 'Add them to the password manager', 'details' => null],
                ['title' => 'Go over the acceptable use and security policies', 'details' => null],
                ['title' => 'Confirm their first sign in works', 'details' => null],
            ],
        ],
        [
            'name' => 'Employee offboarding',
            'description' => 'Closing off access and getting equipment back when someone leaves.',
            'applies_to' => 'employee',
            'collect_equipment' => true,
            'steps' => [
                ['title' => 'Disable their account', 'details' => null],
                ['title' => 'Sign them out everywhere and remove their multifactor methods', 'details' => null],
                ['title' => 'Convert or forward their mailbox as directed', 'details' => 'Ask their manager who should get it.'],
                ['title' => 'Remove them from groups and distribution lists', 'details' => null],
                ['title' => 'Remove their licenses', 'details' => null],
                ['title' => 'Move the files they own to whoever takes over', 'details' => null],
                ['title' => 'Revoke VPN, remote access and app access', 'details' => null],
                ['title' => 'Remove them from the password manager and change shared passwords they knew', 'details' => null],
                ['title' => 'Collect their badge and keys', 'details' => null],
                ['title' => 'Wipe or reimage the equipment that came back', 'details' => null],
            ],
        ],
    ];

    protected $fillable = ['name', 'description', 'applies_to', 'collect_equipment', 'steps', 'organization_id', 'sort'];

    protected function casts(): array
    {
        return ['steps' => 'array', 'collect_equipment' => 'boolean', 'archived_at' => 'datetime'];
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function scopeActive(Builder $query): void
    {
        $query->whereNull('archived_at');
    }

    /** Active ones offered for a client's employee or equipment. */
    public function scopeOfferedFor(Builder $query, string $appliesTo, int $organizationId): void
    {
        $query->active()->where('applies_to', $appliesTo)
            ->where(fn ($q) => $q->whereNull('organization_id')->orWhere('organization_id', $organizationId))
            ->orderBy('sort')->orderBy('name');
    }

    public function appliesToLabel(): string
    {
        return self::APPLIES_TO[$this->applies_to] ?? $this->applies_to;
    }
}
