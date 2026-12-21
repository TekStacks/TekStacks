<?php

namespace App\Install;

/** The browser installer's steps after the token gate, in order. Which one is next is InstallSteps' to say. */
enum InstallStep
{
    /** Connect MariaDB: test it, load the baseline, migrate and write the DB_* keys. */
    case Database;

    /** The address TekStacks is served on and how its HTTPS certificate is obtained. */
    case Address;

    /** Point the cache and queue at Redis, or skip and keep them on the database. Optional. */
    case Redis;

    /** The SMTP server mail goes through, with a test message, or skip and leave mail off. */
    case Mail;

    /** Keep files on this server, or test and connect an S3 compatible bucket. */
    case Storage;

    /** The first company and its admin, then the seal. */
    case Company;
}
