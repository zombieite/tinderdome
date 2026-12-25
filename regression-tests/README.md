# YAA regression tests

Run from the repository root with Docker running. Use PHP 8.4 with PDO MySQL,
GD and mbstring, plus the vendor directory from your local Laravel 12 install
(with Laravel UI, Intervention Image 2, and PHPUnit 11). No dependency changes
or deployment are needed.

On the current Mac setup:

```sh
PHP_BIN=/opt/homebrew/bin/php \
YAA_TEST_VENDOR=/opt/homebrew/var/www/tinderdome/vendor \
bash regression-tests/run.sh
```

If PHP is on your path and dependencies are in this repo's vendor directory,
just run `bash regression-tests/run.sh`. Append `--filter MatchingTest` to
either command to run only the matching tests.

## Isolation

Each run starts a fresh MariaDB 11.4 container with a temporary filesystem and
an automatically assigned loopback port. The runner loads the repo's
`sql/create_*.sql` files into that container and checks a per-run database
token before writing fixtures. It rolls back data changes after each test and
removes the container and temporary files at exit.

The test application loads the repo's routes, controllers, provider, and Blade
templates directly. It does not use the deployed app's .env, bootstrap,
database, or profile photos. The vendor directory supplies dependencies only.
You do not need to sync the working tree first.

## Coverage

- Registration, login, profile edits, owner password reset, and account and
  photo deletion.
- Event creation and editing, public event pages, signup and dropout, and
  matching after the signup count drops.
- Reciprocal matches, one-way quarry selection, blocks and replacements,
  cooldown, and the rule that a blocker cannot drop out to reset eligibility.
- Profile and photo visibility, Firebird, leaderboard photos, upload limits,
  themed upload/replacement/deletion, and comment permissions.
- Theme selection and fallbacks on profiles and candidate cards, search, and
  the post-event rating queue.

These are in-process HTTP and database tests. They do not test browser layout,
Apache/PHP-FPM configuration, TLS, service workers, schema upgrades, or
simultaneous requests from separate clients.

## Reproducing known bugs

Append `--known-bugs` as the first script argument to run only the known bug
reproductions. They assert the behavior we want, so expect a nonzero exit
until the bugs are fixed. The default run excludes them.

1. **An event name containing # breaks the edit link.** Create an event named
   "Camp #2" as the site owner. Open the event page and click "Edit event".
   The event page opens again instead of the editor. The generated link puts
   an unescaped # into the URL, so the browser treats the suffix, including
   /edit, as a fragment.
2. **Registration without optional fields returns HTTP 500.** Submit only
   the required registration fields with a valid signup code. The account
   is not created. The handler reads video_id and description directly even
   though neither field is required. This reproduces an omitted field,
   not the normal browser form sending a blank one.

When a bug is fixed, rerun its reproduction and move the passing test into
the default suite by removing its known-bug grouping.
