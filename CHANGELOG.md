# Changelog

What changed in each release of TekStacks, newest first. New entries go under Unreleased, in sections named Added,
Changed, Fixed, Removed and Security.

## Unreleased

## v1.30.1 (2026-12-21)

### Fixed

- Tables with date columns open again on pages outside a company, such as platform administration added by an installed package.

## v1.30.0 (2026-12-21)

### Added

- Filter any table by its visible sortable columns, with from and to ranges for dates. Filters are kept while you move around.
- Pick the day equipment was assigned when assigning or reassigning it.
- A month and year picker on the renewals calendar.
- Set what a task is about when adding or editing it.
- Clone a task, and claim an unassigned task for yourself.
- Place a location on the map by hand with its latitude and longitude.
- Mark a certificate as issued by your own certificate authority (Internal CA).
- Link related documentation pages to a service.

### Changed

- Help links open the guides on docs.tekstacks.org, and old /help links redirect there.

### Fixed

- Address lookup no longer drops address line 2.
- The API reference lists every endpoint on installs that serve the API from their own address.
- Device library rack face images wider or taller than 6,000 pixels are shrunk instead of refused.
- Editing a warranty contract keeps its end date on the covered equipment.
- Editing a service, license, circuit, subnet or address keeps its dates and fields as they were.
- The equipment and employee lists no longer fail to open, and the Deactivated, Archived, Starred and When filters on the users, organization lists, links, clusters and activity log filter again.
- The activity log's When filter covers whole days in your company's time zone.

### Removed

- The unused Laravel Cashier dependency.
- The bundled Help: the Docker image and release tarball no longer include it, and updating removes an older copy.
