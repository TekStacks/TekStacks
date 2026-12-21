<?php

namespace App\Models;

use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class OidcSettings extends Model
{
    use BelongsToTenant;

    protected $table = 'oidc_settings';

    protected $fillable = ['display_name', 'issuer_url', 'client_id', 'client_secret', 'allowed_domains', 'default_role_id'];

    protected $hidden = ['client_secret'];

    protected function casts(): array
    {
        return ['client_secret' => 'encrypted', 'allowed_domains' => 'array', 'tested_at' => 'datetime', 'only_way_in' => 'boolean', 'debug' => 'boolean'];
    }

    public static function current(): ?self
    {
        return self::query()->first();
    }

    /** @return BelongsTo<Role, $this> */
    public function defaultRole(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'default_role_id');
    }

    public function allowsEmail(string $email): bool
    {
        $domain = Str::lower(Str::afterLast($email, '@'));

        return str_contains($email, '@') && in_array($domain, $this->allowed_domains ?? [], true);
    }
}
