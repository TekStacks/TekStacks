<?php

namespace App\Imports;

use App\Models\License;

/**
 * Licenses as a row carries them: their software and vendor by name, who their seats go to, their term and status by key
 * or name, dates as days and seats and cost as numbers. A license is matched by its software and its name together; a
 * row naming no license name matches the software's license with none. Software or a vendor not recorded yet is
 * proposed on its own, and the license waits until it is applied.
 */
final class IncomingLicenses extends IncomingRecords
{
    public const LISTS = ['software' => ['software', 'software_id'], 'vendor' => ['vendors', 'vendor_id']];

    public const CHOICES = ['kind' => License::KINDS, 'term' => License::TERMS, 'status' => License::STATUSES];

    public const DATES = ['purchased_on', 'expires_on'];

    public const NUMBERS = ['seats', 'cost'];

    /**
     * The source's own id for the license a row names, by its software and name together.
     *
     * @param  array<string, string>  $values
     * @return array<string, string>
     */
    public static function sourceIds(array $values): array
    {
        return isset($values['software']) ? ['software' => "license:{$values['software']}/".($values['name'] ?? '')] : [];
    }

    /** How a person names the license: its software, then its name. */
    public static function described(License $license): string
    {
        return $license->label();
    }

    /**
     * The license of the row's software with the row's name, or with none when the row names none, and the field it
     * matched on.
     *
     * @param  array<string, string>  $values
     * @return array{0: ?License, 1: ?string}
     */
    public static function matching(array $values): array
    {
        $software = isset($values['software']) ? self::listed('software', $values['software']) : null;
        if ($software === null) {
            return [null, null];
        }
        $query = License::query()->where('software_id', $software);
        isset($values['name']) ? $query->where('name', $values['name']) : self::whereBlank($query, 'name');
        $license = $query->first();

        return [$license, $license === null ? null : 'software'];
    }
}
