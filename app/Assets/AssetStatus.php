<?php

namespace App\Assets;

/**
 * The behavior behind a tenant's status, not its name. A tenant names and
 * colors its own statuses (App\Models\Status); three of them carry a role
 * that the code acts on, and every other status is Other.
 */
enum AssetStatus: string
{
    case InStock = 'in_stock';      // role: available
    case Assigned = 'assigned';     // role: assigned
    case Disposed = 'disposed';     // role: disposed
    case Other = 'other';           // any plain label: in repair, lost, staged

    public static function fromRole(?string $role): self
    {
        return match ($role) {
            'available' => self::InStock,
            'assigned' => self::Assigned,
            'disposed' => self::Disposed,
            default => self::Other,
        };
    }

    public function role(): ?string
    {
        return match ($this) {
            self::InStock => 'available',
            self::Assigned => 'assigned',
            self::Disposed => 'disposed',
            self::Other => null,
        };
    }

    /** Counts as equipment the tenant has: everything but disposed. */
    public function isActive(): bool
    {
        return $this !== self::Disposed;
    }
}
