<?php

namespace App\Assets;

enum DisposalMethod: string
{
    case Decommissioned = 'decommissioned';
    case Surplus = 'surplus';
    case Recycled = 'recycled';
    case Scrapped = 'scrapped';
    case Sold = 'sold';
    case Donated = 'donated';

    public function label(): string
    {
        return match ($this) {
            // Every method says where the equipment went. The stored value stays decommissioned.
            self::Decommissioned => 'In storage',
            default => ucfirst($this->value),
        };
    }
}
