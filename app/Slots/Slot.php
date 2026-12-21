<?php

namespace App\Slots;

/**
 * The places on core pages that take what packages add (SlotRegistry).
 *
 * @api
 */
enum Slot
{
    /** Every account's own Security page, a company user's and a platform admin's alike: sections. */
    case Security;

    /** A company user's own Security page only: sections. */
    case CompanySecurity;

    /** The company's Users table: sections below the table, columns and row actions. */
    case Users;

    /** The Users table's Reactivate modal: fields, whose values reach UserReactivated as its options. */
    case Reactivate;

    /** The company's Employees page: sections above the table. */
    case Employees;

    /** The dashboard's Employees card: figures, after its own. */
    case EmployeesCard;

    /**
     * The platform admin's page for one company: sections below its summary, each given the company as `company`, and
     * columns on its users table.
     */
    case AdminCompany;

    /** The platform admin's Companies table: row actions, after Manage. */
    case AdminCompanies;

    /** An asset's page: sections after its own panels, before History, each given the asset as `subject`. */
    case AssetPage;

    /** An employee's page: sections after its own panels, each given the employee as `subject`. */
    case EmployeePage;

    /**
     * Every signed in company page: sections drawn once after the page's own content, such as a panel that slides out.
     */
    case Layout;

    /** The profile menu on every signed in company page: sections drawn as items after Help guides, each one `<li>`. */
    case ProfileMenu;
}
