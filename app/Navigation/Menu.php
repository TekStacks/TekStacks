<?php

namespace App\Navigation;

/**
 * The menus a package can add items to.
 *
 * @api
 */
enum Menu
{
    /** The company sidebar, on a company's host. */
    case Company;

    /** The platform admin sidebar, on the admin host. */
    case Admin;
}
