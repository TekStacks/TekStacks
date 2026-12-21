<?php

namespace App\Http\Resources;

/** One of a client's departments, for GET /v1/departments (read only). */
class DepartmentResource extends ListEntryResource
{
    public const OBJECT = 'department';
}
