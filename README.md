# TekStacks

IT asset management for one company on a server you control: what each piece of equipment is, who holds it, what
covers it, and when it is due to be replaced. TekStacks Community is the self-hosted edition, licensed under the GNU
Affero General Public License.

## What it does

- **Equipment:** types and makes, models, each maker's own identifiers (Dell service tag, Lenovo MT and MTM, HP
  product number), custom fields, statuses and locations.
- **Tags and scanning:** asset tag series with automatic numbering, printable labels, and a scan box that finds
  equipment by tag or serial.
- **Assignment:** hand equipment and its accessories to employees; every change of hands keeps a snapshot, and check
  in records what did not come back.
- **Lifecycle:** lifetimes per type, an end of life list, warranty contracts, vendors and disposal with drive
  sanitization.
- **Beyond equipment:** services, software and licenses, network records, documentation, files, checklists, changes,
  tasks and a Vault for secrets.
- **Accounts:** roles built on permissions, passkeys and two factor sign in, and sign in through an OIDC provider.
- **Audit:** every write by every person, append only.

## Stack

Laravel 12 on PHP 8.4 or newer, Livewire 4, Tailwind 4, and Filament 5 used as standalone components (tables, forms,
actions, notifications) inside Livewire pages. Fortify handles sign in, spatie/laravel-permission the roles, and
MariaDB stores the data. Redis is optional. Help is at [docs.tekstacks.org](https://docs.tekstacks.org). The app's
layout is built from Cruip's Mosaic template; `LICENSE` lists the files under Cruip's license.

## Run it with Docker

On a Linux server with Docker Engine and the Compose plugin, download the latest release's three files into a folder
of their own, copy the settings template to `.env` and start the stack:

```sh
sudo mkdir -p /opt/tekstacks
sudo chown "$USER" /opt/tekstacks
cd /opt/tekstacks
curl -fsSLO https://github.com/TekStacks/TekStacks/releases/latest/download/compose.yaml
curl -fsSLO https://github.com/TekStacks/TekStacks/releases/latest/download/compose.https.yaml
curl -fsSLO https://github.com/TekStacks/TekStacks/releases/latest/download/compose.env.example
cp compose.env.example .env
docker compose up -d
docker compose logs app
```

The stack runs the published image of that release, `ghcr.io/tekstacks/tekstacks`, at the version `compose.yaml`
names. `compose.https.yaml` publishes ports 80 and 443 for TekStacks' own HTTPS; behind a proxy on the same server,
take it out of `COMPOSE_FILE` in `.env`. Its data goes in `./data` beside `compose.yaml` unless `TEKSTACKS_DATA` in `.env` names another folder, such as
`/srv/tekstacks`.

The log ends with the address to open and an install token. Open it in a browser, paste the token, and the installer
sets up the address, HTTPS, mail, file storage and your first admin. MariaDB and Redis run in the same stack unless
you point TekStacks at your own; `.env` holds the stack's settings, each one listed in `compose.env.example`.

The [Self-hosting](https://github.com/TekStacks/docs/tree/main/self-hosting) section of the help site covers the Docker install in full,
building the image from source, a bare metal install from a release tarball, HTTPS, the lite profile for small
machines, updating, and backup and restore.

## Develop it

You need PHP 8.4 or newer with the extensions the bare metal guide lists, Composer, Node 22 or newer, and a MariaDB
server. Redis is optional.

```sh
cp .env.example .env    # set APP_URL to the address you serve it on, and the DB_ settings
composer install        # also publishes Filament's assets
php artisan key:generate
npm ci
php artisan migrate --seed
npm run build           # or npm run dev for Vite with live reload
```

Point a web server at `public/`, or run `composer dev`, which starts `php artisan serve`, a queue worker, the log
viewer and Vite together; run `php artisan schedule:work` beside it. The seeder makes a demo company; sign in as
`test@example.com` with the password `password`. It refuses to run in production.

Packages extend TekStacks without changing the core: their own pages, menu items, scheduled commands and sign in
methods. The [Developers](https://docs.tekstacks.org/developers/) section of the help site documents the extension
points.

## Tests and style

The tests run on MariaDB, in a database of their own named in `phpunit.xml` (`tekstacks_testing` unless you set
`DB_DATABASE`):

```sh
php artisan test        # the PHP suite
npm test                # the JavaScript tests
vendor/bin/pint         # formats the PHP
```

Every feature test that writes asserts the audit entry it produced. `CODING_STANDARDS.md` covers what Pint cannot
check, and `GLOSSARY.md` the words TekStacks uses with the people who use it.

## Help

- Using TekStacks: the help site, [docs.tekstacks.org](https://docs.tekstacks.org).
- Installing and running it: the [Self-hosting](https://github.com/TekStacks/docs/tree/main/self-hosting) section.
- Questions, install help and support: GitHub Discussions, in the
  [Q&A](https://github.com/TekStacks/TekStacks/discussions/categories/q-a) category.
- Bugs and feature requests: GitHub issues on [TekStacks/TekStacks](https://github.com/TekStacks/TekStacks/issues).
- Security problems: report them privately, as [SECURITY.md](SECURITY.md) says.

## Contributing

[CONTRIBUTING.md](CONTRIBUTING.md) covers reporting a bug, submitting a pull request and the contributor license
agreement. [ROADMAP.md](ROADMAP.md) lists the large features planned and not yet started.

## License

GNU Affero General Public License, version 3 or later, except the theme files `LICENSE` lists. If you run a modified
TekStacks for other people, the license asks you to offer them its source.

The name and the logo are not covered by the license: [TRADEMARKS.md](TRADEMARKS.md) says how to use them, and that a
fork takes a name of its own.
