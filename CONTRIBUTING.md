# Contributing to TekStacks

Thanks for helping. Bug reports, fixes and new features are all welcome, and everything happens on GitHub at
[TekStacks/TekStacks](https://github.com/TekStacks/TekStacks).

## Asking a question

Questions, install help and support go to
[Discussions](https://github.com/TekStacks/TekStacks/discussions/categories/q-a), in the Q&A category.
Issues are for bugs and feature requests.

## Reporting a bug or asking for a feature

Open an issue on [GitHub](https://github.com/TekStacks/TekStacks/issues). For a bug, say which version you run, how you
installed it (Docker or bare metal), what you did, what you expected and what happened instead. Logs and screenshots
help; remove anything private from them first.

Search the open issues before you file, and add to an existing one rather than opening a second.

A security problem never goes in a public issue. [SECURITY.md](SECURITY.md) says how to report one privately.

## Submitting a change

1. For anything larger than a small fix, open an issue first and say what you plan, so nobody builds the same thing
   twice and the approach is agreed before you spend the time.
2. Fork the repository and make your change on a branch of your fork.
3. Follow [CODING_STANDARDS.md](CODING_STANDARDS.md), and use the words in [GLOSSARY.md](GLOSSARY.md) for the things
   TekStacks tracks. Format the PHP with `vendor/bin/pint`.
4. Add or update tests for what you changed, and run `php artisan test` and `npm test`. Every feature test that writes
   asserts the audit entry it produced.
5. Keep each commit to one change with a one line subject.
6. Open a pull request against `main`. Say what it changes and why, and link the issue it addresses.

## Changing the Help guides

The Help guides, including the self-hosting guide, live in their own repository,
[TekStacks/docs](https://github.com/TekStacks/docs), and are published at [docs.tekstacks.org](https://docs.tekstacks.org).
A change to a guide is a pull request there, not here.

## The contributor license agreement

Before a pull request can be merged, its author signs the [contributor license agreement](CLA.md) (CLA), once. The first
time you open a pull request, a bot comments on it with a link to the agreement and the sentence to reply with;
replying with that sentence signs it, and covers every later pull request too.

The agreement grants Lithium Holdings, LLC, which holds the copyright in TekStacks, a copyright license to your
contribution and a patent license to any of your patents it needs, with the right to relicense your contribution under
other terms. You keep the copyright in your work. If you contribute on behalf of your employer, the
[corporate version of the agreement](CLA-CORPORATE.md) is signed by someone who can sign for them.

## What happens next

The tests and Pint run on your pull request automatically, and a failing run needs fixing before it is merged. A
maintainer then reads the change and either merges it or replies with what should change. Changes that need
discussion go back to the issue.

## License

By contributing you agree that your contribution is licensed under the GNU Affero General Public License, version 3
or later, as the rest of TekStacks is.
