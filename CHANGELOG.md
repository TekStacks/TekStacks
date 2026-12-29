# Changelog

What changed in each release of TekStacks, newest first. New entries go under Unreleased, in sections named Added,
Changed, Fixed, Removed and Security.

## Unreleased

## v1.33.1 (2026-12-29)

### Security

- Updated nette/php-generator to 4.2.7, which fixes a high severity advisory (GHSA-gf66-crvh-w4mc), and league/commonmark to 2.12.1.

## v1.33.0 (2026-12-28)

### Added

- Several MAC addresses on every equipment type, each with a label and, if you like, one of the equipment's ports. Search finds equipment by any of them.
- A spreadsheet import can send several columns to MAC address, each with its own label. It adds addresses and never replaces one.
- The API reads and writes an equipment's MAC addresses, and its search accepts one.
- Lookup history under Resources. DNS report, Whois, Mail check and IP lookup save each lookup for everyone in the company, show one under 30 days old again, and list recent targets. Admins can remove an entry, which is logged. A lookup of your own IP address is never saved.
- Show all on Whois displays the registry's and the registrar's full replies.
- An equipment custom field can apply to several equipment types, so one Wi-Fi MAC field covers laptops and desktops and stays off servers and monitors. Existing fields keep their type.

### Changed

- The single MAC address field is now the MAC address list. A value that is not a MAC address, or that other equipment of the same client already holds, moves to the equipment's notes.
- Breaking: in the v1 API a custom field has `types`, a list of equipment types, in place of `type`, on reads and on add and edit. Clients that read or send `type` need updating.

### Fixed

- On a self-hosted server whose firewall blocks outbound DNS, the DNS report now says so and names the ports it needs.

## v1.32.0 (2026-12-26)

### Added

- The circuit map legend has a switch for each status, so you can hide active, planned or disconnected circuits.
- A source added by a package can now sync from the Sources page: its key is tested when you add it, it syncs daily or with Sync now, and it proposes a status change for anything the provider no longer has.
- A connection shows why its last sync failed, and people who manage sources are told after three failures in a row.
- DigiCert is built in: add a connection with a View Only key and your SSL certificates arrive as services, kept current through renewals and revocations.

### Changed

- The circuit map's status dropdown is replaced by the legend switches.
- Importer messages say that invalid and already listed rows wait under Needs fixing.
- Some screen text now matches the app, and a company's own device model is marked Yours on the equipment form and page.

### Fixed

- Saving Mail settings or running `mail:setup` no longer switches an install on another mailer, such as SES, to SMTP.

## v1.31.0 (2026-12-25)

### Added

- Import any record type from a CSV file. Columns are matched for you, mappings can be saved, and Snipe-IT and IT Glue exports have ready-made ones.
- Download a CSV template for each record type, with sample data if wanted.
- Review an import before completing it: compare rows with existing records, edit them, and decide each conflict.
- Incoming updates: apply or reject changes one at a time or in bulk, with filters. A rejected value is not proposed again, and a record shows where its values came from.
- Undo an applied import or sync batch.
- A Sources page for connections and their credentials, per client, with auto-apply if wanted. An employee missing from a full sync is proposed as left.
- A daily notice when incoming updates are waiting, and incoming updates through API v1.
- DNS report, Whois, Mail check and IP lookup under Resources. A domain in Services opens its DNS report or Whois in one click.
- IP lookup shows an address's location once a company adds its own GeoLite2 key under Administration.
- Create and add another when adding a service, keeping the values that repeat.
- A "Who is reminded" list in Settings for service and license renewals, with users and plain email addresses. A company that manages clients can give a client its own list.
- Reminders can be turned off for one service or license, and Choose people now works on licenses too.
- Domains are looked up at their registry: expiry, registrar and nameservers fill in and stay current, including while a domain is being added.
- DNS hosted at can link to a service.
- A domain can be marked Let go.
- The people who get a record's renewal reminders also hear when its domain or certificate check fails three times in a row, unless its reminders are off.
- A default field in Settings, under Equipment fields: a new equipment form opens with the cursor in it.

### Changed

- Employee and device model imports now wait for review, and importing employees needs the import permission.
- Imports run in the background. Excel files are not read: save them as CSV UTF-8.
- IMPORT_MAX_PEOPLE_ROWS is now IMPORT_MAX_EMPLOYEE_ROWS. Rename it if you set it.
- A queued job that dies is retried after 31 minutes, so long jobs are not run twice.
- A failed domain or certificate check says what went wrong, such as a timeout or a refused connection, and failed outbound calls are written to the application log.
- Once a "Who is reminded" list applies, adding a service or license no longer subscribes the person who added it.
- Certificate expiry and issuer are read from the hostnames, and typed only for internal or unreachable certificates.
- API v1 follows the same domain and certificate rules as the screens.

### Fixed

- A company export holds every device model you added, and a restore keeps their aliases, full depth, port runs and specs.
- A long data export is no longer picked up twice.
- A company export holds license keys readable, so a restore brings each key back. Before, a restored key could not be read.
- Choose people on a service or subscription saves after a chosen person is deactivated or can no longer see services.
- A check problem too long to save no longer makes Check now fail without a message.
- Deactivating someone chosen to hear about found equipment no longer stops Settings from saving.
- Changes to who is reminded of a service or license are now written to the activity log.
- Save and add another puts the cursor back on the new form.
- A company export keeps license seats held by people and virtual machines.
- Replacing a license key is recorded in the activity log, without the key.
- Mail check fails an MX record that holds an IP address instead of passing it.

### Security

- A failed address lookup can no longer write the map service key to the log.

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
