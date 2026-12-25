<?php

namespace App\Imports;

use App\Models\VirtualMachine;
use Illuminate\Validation\ValidationException;

/**
 * Virtual machines as a row carries them: their cluster and vendor by name, their kind and status by key or name, and
 * their vCPUs and memory as numbers. A vendor not on the list yet is proposed; a cluster never is, so a virtual machine
 * naming one not recorded is refused until it is.
 */
final class IncomingVirtualMachines extends IncomingRecords
{
    public const LISTS = ['vendor' => ['vendors', 'vendor_id'], 'cluster' => ['clusters', 'cluster_id']];

    public const CHOICES = ['kind' => VirtualMachine::KINDS, 'status' => ['active' => 'Active', 'inactive' => 'Inactive']];

    public const NUMBERS = ['vcpus', 'memory_gb'];

    /**
     * The vendor names a row's values give that are not on the list yet.
     *
     * @param  array<string, array{old: ?string, new: ?string}>  $values
     * @return list<array{0: string, 1: string}>
     */
    public static function unlisted(array $values): array
    {
        return parent::unlisted(array_diff_key($values, ['cluster' => true]));
    }

    /**
     * The key of the entry with this name on a named field's list.
     *
     * @throws ValidationException when the list does not have it yet
     */
    protected static function listedOrRefused(string $field, string $name): int
    {
        if ($field === 'cluster') {
            return self::listed($field, $name)
                ?? throw ValidationException::withMessages([$field => "The cluster \"{$name}\" is not recorded yet. Add it, then apply this again."]);
        }

        return parent::listedOrRefused($field, $name);
    }
}
