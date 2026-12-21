<?php

namespace App\Models;

use App\Audit\Audited;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\Concerns\BelongsToOrganization;
use App\Vault\Vault;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One secret in the company's Vault: a password, token, key pair, certificate or note, on
 * any number of records (secret_links). The secret parts are one ciphertext, never logged; the label, kind, username,
 * link, public part and note are not secret and show to people who can see secrets. Anyone who can see a record it is
 * on sees only that it exists and its label.
 */
class Secret extends Model
{
    use Audited;
    use BelongsToOrganization;
    use HasPublicId;

    public const PUBLIC_ID_PREFIX = 'sec';

    /** kind => [label, the secret parts it holds, what its public part is called (null: none)] */
    public const KINDS = [
        'password' => ['Password', ['value' => 'Password'], null],
        'token' => ['Token or API key', ['value' => 'Token'], null],
        'key_pair' => ['Key pair', ['value' => 'Private key', 'passphrase' => 'Passphrase'], 'Public key'],
        'certificate' => ['Certificate', ['value' => 'Private key', 'passphrase' => 'Passphrase'], 'Certificate and chain'],
        'note' => ['Secure note', ['value' => 'Note'], null],
    ];

    protected $fillable = ['kind', 'label', 'username', 'public_part', 'note', 'expires_on'];

    /** The ciphertext never enters the activity log; that it changed does, through updated_at. */
    protected array $auditExcept = ['ciphertext'];

    protected $hidden = ['ciphertext'];

    protected function casts(): array
    {
        return ['expires_on' => 'date', 'rotated_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        // Deleted from the Vault: each record it was on records that it went.
        static::deleting(function (Secret $secret) {
            Vault::records($secret)->each(fn (Model $record) => Vault::onRecord($record, 'secret_deleted', $secret));
        });
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind][0] ?? $this->kind;
    }

    /** @return array<string, string> part => label */
    public function parts(): array
    {
        return self::KINDS[$this->kind][1] ?? ['value' => 'Value'];
    }

    public function publicPartLabel(): ?string
    {
        return self::KINDS[$this->kind][2] ?? null;
    }

    /** @return HasMany<SecretLink, $this> */
    public function links(): HasMany
    {
        return $this->hasMany(SecretLink::class);
    }

    /** @return HasMany<SecretVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(SecretVersion::class)->orderByDesc('id');
    }

    /** @return BelongsTo<User, $this> */
    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by_user_id');
    }

    /** Whether it is linked to this record. */
    public function isOn(Model $record): bool
    {
        return $this->links()->where('linkable_type', $record->getMorphClass())->where('linkable_id', $record->getKey())->exists();
    }
}
