<?php

namespace App\Support;

use App\Tenancy\OrganizationScope;
use App\Tenancy\SharedOrTenantScope;
use App\Tenancy\TenantScope;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use RuntimeException;

/** About 58 bits, so an id says nothing about how many records exist and cannot be guessed. */
class PublicId
{
    private const ALPHABET = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public const LENGTH = 10;

    public static function generate(string $prefix): string
    {
        return $prefix.'_'.self::characters(self::LENGTH);
    }

    public static function characters(int $length): string
    {
        $random = '';
        for ($i = 0; $i < $length; $i++) {
            $random .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }

        return $random;
    }

    /**
     * Global scopes are lifted: under the tenant scope a check would see only one tenant's rows and could mint an id
     * another tenant already has.
     *
     * @param  class-string<Model>  $modelClass
     */
    public static function generateUnique(string $modelClass, string $prefix): string
    {
        if (! is_subclass_of($modelClass, Model::class)) {
            throw new InvalidArgumentException("Not an Eloquent model: {$modelClass}");
        }

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $candidate = self::generate($prefix);
            if (! $modelClass::query()->withoutGlobalScopes([TenantScope::class, OrganizationScope::class, SharedOrTenantScope::class, 'client'])->where('public_id', $candidate)->exists()) {
                return $candidate;
            }
        }

        throw new RuntimeException("Could not generate a unique public_id for {$modelClass}.");
    }

    public static function looksLike(mixed $value, string $prefix): bool
    {
        return is_string($value) && (bool) preg_match('/^'.preg_quote($prefix, '/').'_['.self::ALPHABET.']{'.self::LENGTH.'}$/', $value);
    }
}
