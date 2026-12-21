<?php

namespace App\Http\Resources;

/** One of a client's accessories, handed out with equipment, for GET /v1/accessories (read only). */
class AccessoryResource extends ListEntryResource
{
    public const OBJECT = 'accessory';
}
