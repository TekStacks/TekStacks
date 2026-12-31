# Changelog

What changed in each release of TekStacks, newest first. New entries go under Unreleased, in sections named Added,
Changed, Fixed, Removed and Security.

## Unreleased

## v2.0.0 (2026-12-31)

### Added

- A VPLS / Metro Ethernet circuit type, on the form, in the circuit list, in spreadsheet imports and in the v1 API as `vpls`, with its own color on the circuit map.
- An internet circuit can say whether it is Dedicated (DIA) or Broadband. Circuits already recorded say neither until you set it.
- A point to point or dark fiber circuit can say "We own it", for a run with no provider such as fiber between two of your buildings. It has no provider, account numbers, support phone or monthly cost, and marking a recorded circuit owned clears them. The circuit list, its page, search and the circuit map show it as Owned, and the map's provider filter lists Owned.
- Private networks, a new list under Infrastructure: name an MPLS or VPLS network once and see the circuits and locations on it. An MPLS or VPLS circuit can pick its private network, or add one without leaving the form, in place of a second location. Deleting a network keeps its circuits.
- The circuit map's Schematic draws each private network as a cloud with a line from every circuit into it. You can drag it, and it fades with the filters. On the Street map, a location's popup names its private networks.
- A location's page names each private network it is on and lists the other locations there, and its diagram continues each circuit to its network.
- A circuit can name the circuit it replaces, and each one's page links to the other. Once the new circuit is active, TekStacks offers to mark the old one disconnected, with today's date filled in, or you can leave it as it is.
- A planned circuit has a planned install date, and a disconnected one the date it ended.
- The v1 API reads and writes a circuit's `owned`, `internet_service`, `private_network`, `replaces`, `planned_install_on` and `disconnected_on`, and lists, reads, adds and edits private networks at `/v1/private-networks`. Marking a circuit active through the API leaves the one it replaces as it is.
- A circuits spreadsheet has columns for Owned, Internet service, Private network, Planned install and Disconnected. A row naming a private network that is not recorded waits under Needs fixing, and None takes a circuit off its network. Undoing such an import brings back the internet service, private network, provider details and dates it cleared.
- Files on a circuit, such as its contract, an install order or a photo of the building entry. Upload one on the circuit's page or attach one already in Files. Taking it off, or deleting the circuit, keeps it in Files.
- Importing a company export brings back private networks, owned circuits, which circuit replaces which, planned install and disconnected dates, the files on a circuit whatever their type, and where the circuit map's clouds were dragged. A circuit whose provider is not in the export comes in without one, where it was refused before.
- The demo company's school, Maple Grove Academy, shows a private network joining three campuses, dark fiber it owns between two buildings, and a planned internet circuit that replaces an active one, with its install order attached.
- Employee custom fields on locations: a field such as Branch manager or Safety officer names one of your employees, and the location page shows their contact card. It is marked Left once they leave.
- Add an employee from an Employee field without leaving the location.
- The Locations list has a column and a filter for each Employee field.
- A spreadsheet import matches an Employee field by email, and exports, company imports and the API carry it.
- Importing a spreadsheet asks for a default value for each required field the file has no column for, such as the Type of new equipment, and starts once every one has a column or a value. Any other field can be given a value too. Every new record takes it, and records that already exist keep theirs.
- Leave out the rest, when matching a spreadsheet's columns, leaves out every column not matched yet.
- Tick rows in an import review, or every row on every page, and Set a field gives them all one value at once.
- A Rooms page under Infrastructure lists every room with its location and number of racks.
- Documentation is organized in spaces, one for each topic, each with a home page, a short description and its page count. Star the spaces you use to keep them at the top of your own list. People who manage documentation create, rename, reorder and archive spaces, and restoring one brings back the pages archived with it.
- A documentation page opens beside its space's page tree, with breadcrumbs above the title, On this page listing its headings, a link on every heading, and the previous and next pages below. On a phone the tree and the headings fold away.
- Drag a page in the tree to change its order or put it under another page, or use Move to send it to another space. Its subpages go with it, and links to it keep working.
- Search documentation in one space or in every space. Each result names its space and the pages above it.
- In a company that manages clients, each client has its own documentation spaces, and the company's own spaces can be read while you work in any client.
- The v1 API lists, reads, adds, edits and archives documentation spaces at `/v1/docs/spaces`, reads a space with its page tree, and filters pages by `space`. A page names its `space` and `parent`.

### Changed

- The circuit form starts with Type (called Kind before), explains each type in a line and asks only for the locations that type has: one for Internet and Cellular, From and To for the others. A circuit's page, the circuit list and the activity log use the same words, and A end and Z end are gone from the screen.
- Changing a circuit's type clears what the new type does not use: the far end for Internet and Cellular, Dedicated or Broadband for anything but Internet, and the line, IMEI and SIM for anything but Cellular.
- A spreadsheet row for a circuit that lacks a location its type needs waits under Needs fixing, named, so you can type it in. The sample circuits now have their locations.
- Breaking: adding or editing a circuit is refused without the ends its type needs, on screen, in the v1 API and in a spreadsheet import. `internet` needs its location, `p2p` and `dark_fiber` need both `a` and `z`, and `mpls`, `vpls` and `other` need `a`. An end counts when it has a location, or equipment that is at one. `cellular` needs none. The API's field names are the same. Circuits saved before this stay as they are until someone edits them, and a company export with such circuits still imports.
- The branch manager on a location is now an Employee field named Branch manager. Updating moves the people already set. This cannot be fully undone, so back up your database first.
- Locations, Departments and Accessories each remember their own columns, filters and sorting.
- Breaking: in the v1 API a location no longer has `manager`. The employee is under `custom`, by the field's key. Clients that read or send `manager` need updating.
- Side menu: Locations is now under Infrastructure, Departments under People and access, and Vendors under Software and renewals. Their addresses stay the same.
- In a company that manages clients, every source connection belongs to one client, picked when it is added. A connection saved without one collects nothing until its client is picked on the Sources page, which moves its waiting updates to that client to be reviewed. The client cannot be changed later: add another connection for another client.
- In a company that manages clients, you always work in one client. All clients is gone from the client switcher, no list shows records of several clients together, and anyone who was on All clients lands in the client they last worked in. API tokens that cover every client, reminders and the calendar feed work as before.
- In a company that manages clients, the incoming updates email says how many wait for each client.
- In a company that manages clients, the warranty and end of life email names the client on each line.
- Breaking: in the v1 API, applying an incoming update no longer takes `in_client`. An update with `needs_client` waits until its connection's client is picked on the Sources page.
- Breaking for packages: `ApplyIncomingUpdate::apply()` no longer takes a client, and `Intake` refuses records sent through a connection that has no client, in a company that manages clients.
- Breaking for packages: no page is ever shown across every client, so a page needs no check for it. `Tenancy::useAllOrganizations()` stays for background work.
- Documentation folders are now spaces. Updating turns each top folder into a space and each folder inside one into a page that holds its pages, and pages in no folder go in a space named General. Pinned pages stay pinned, now on their space's home page. The old folders are then deleted, which cannot be undone, so back up the database before you update.
- Renaming a documentation page leaves it where it is in the tree. New pages still go in A to Z.
- Company exports carry documentation spaces and the order of pages. An export made before spaces still imports, with its folders turned into spaces.
- Breaking: in the v1 API a documentation page no longer has `folder`. Use `space` and `parent`. A request that still sends `folder` is refused.
- Breaking for packages: `DocFolder` and `App\Docs\Folders` are gone. `SavePage` no longer takes a folder: it takes a space as a later, optional argument, and `move()` is now `moveTo()`.

### Fixed

- The Street map draws circuits between the same two locations side by side, so each one can be seen, hovered and opened. Only the top one showed before.
- In a company that manages clients, a link in a reminder email, a found equipment email or the calendar feed opens its record whichever client you are working in, and moves you to the record's client. It used to say the page was not found.
- A documentation page whose parent page was archived can be edited and saved again, and stays where it is.
- The street map follows its provider, kind and status filters while the map is still loading. It used to keep showing the circuits filtered out.

### Security

- Updated openspout/openspout to 4.33.3, which fixes a medium severity advisory (GHSA-2fvc-2hc6-3v92): a crafted Excel file could make reading it very slow.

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
