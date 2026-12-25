<?php

namespace App\Imports;

use App\Models\Link;
use Illuminate\Database\Eloquent\Model;

/** Links as a row carries them: how a person signs in by key or name. A new link is the current client's own. */
final class IncomingLinks extends IncomingRecords
{
    public const CHOICES = ['sign_in' => Link::SIGN_IN];

    /**
     * A row's values as the link write class takes them, a new link kept to the current client.
     *
     * @param  array<string, ?string>  $values
     * @return array<string, mixed>
     */
    public static function toWrite(array $values, ?Model $record): array
    {
        return $record === null ? [...$values, 'every_client' => false] : $values;
    }
}
