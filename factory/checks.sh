#!/usr/bin/env bash
# The repo's checks. Exit 0 only when the branch is fit to review.
#
# The gate runs this script from the main checkout with the job's worktree as
# the working directory. Keep it fast, deterministic and non-interactive: no
# watch modes, no prompts, nothing that rewrites files.
#
# The unit tests need the framework of a Joomla installation (see
# tests/README.md). Give its folder in KUNENA_TEST_JOOMLA, either in the
# environment or in factory/checks.env (gitignored, one line):
#
#   KUNENA_TEST_JOOMLA=/path/to/joomla
#
# The Integration suite runs on the database server of that installation, in
# the database <its database>_phpunit (made when it is not there, never the
# database of the site: see tests/Integration/README.md). Jobs running side by
# side would share that database, so keep `concurrency` at 1 in config.json,
# or give each job a database of its own in KUNENA_TEST_DB_NAME.
#
# With FACTORY_CYPRESS=1 (the gate sets it; the builder's hook and a run by
# hand don't) the Cypress specs run too, all but the install specs, on the
# Joomla site of the tests. Give its folder in factory/checks.env as well:
#
#   KUNENA_TEST_SITE=/path/to/the/site/of/the/tests
#
# factory/bin/site-cypress points the links of that site at the worktree for
# the run and back afterwards. A test which fails is run again on the main
# checkout: when it fails there too it is listed and ignored, so only what
# the branch breaks fails the checks. The database of the site is not upgraded: a
# branch which changes the schema needs that done by hand.
set -euo pipefail

FACTORY="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"

if [ -f "$FACTORY/checks.env" ]; then
  # shellcheck disable=SC1091
  . "$FACTORY/checks.env"
fi

if [ -z "${KUNENA_TEST_JOOMLA:-}" ] || [ ! -f "$KUNENA_TEST_JOOMLA/libraries/loader.php" ]; then
  echo "checks.sh: set KUNENA_TEST_JOOMLA to a Joomla installation (in the environment or in factory/checks.env)." >&2
  exit 1
fi
export KUNENA_TEST_JOOMLA

base="$(sed -n 's/.*"base_branch": *"\([^"]*\)".*/\1/p' "$FACTORY/config.json")"

# While this file is there the dashboard says that the job is being tested: a builder runs these checks itself too. It holds
# the time of the start.
testing=""
psalm=""
held=""
rector_tmp=""
if [ -f "$FACTORY/jobs/$(basename "$PWD")/job.json" ]; then
  testing="$FACTORY/jobs/$(basename "$PWD")/.testing"
  date +%s > "$testing"
fi

finish() {
  [ -z "$testing" ] || rm -f "$testing" || true
  [ -z "$held" ] || rmdir "$held" 2>/dev/null || true
  [ -z "$psalm" ] || kill "$psalm" 2>/dev/null || true
  [ -z "$rector_tmp" ] || rm -rf "$rector_tmp" || true
}
trap finish EXIT

echo "== composer validate"
composer validate --no-check-all --strict

# A fresh worktree has no vendor/ (it is gitignored). Install only when it is
# missing or older than the lock file, so a checkout that is in sync is left alone.
if [ ! -f vendor/autoload.php ] || [ composer.lock -nt vendor/composer/installed.json ]; then
  echo "== composer install"
  composer install --no-progress --no-interaction
fi

# Psalm takes the longest of the checks (a minute or more): it runs next to the others, its result comes after them.
psalm_log="$(mktemp)"
vendor/bin/psalm --no-progress > "$psalm_log" 2>&1 &
psalm=$!

echo "== JavaScript (syntax and the tests of the editor)"
npm run --silent test:js

# ESLint and Stylelint are in node_modules/ of the main checkout: a worktree has none, and Node also looks in the folders above
# .worktrees/. The rules are the branch's own; a branch older than them uses those of the main checkout.
echo "== ESLint (mistakes in the JavaScript)"
main="$(dirname "$FACTORY")"
if [ ! -f "$main/node_modules/eslint/bin/eslint.js" ] || [ ! -f "$main/node_modules/stylelint/bin/stylelint.mjs" ]; then
  echo "checks.sh: ESLint or Stylelint is missing. Run npm install in $main." >&2
  exit 1
fi
rules=.
[ -f eslint.config.mjs ] || rules="$main"
node "$main/node_modules/eslint/bin/eslint.js" . --max-warnings 0 --config "$rules/eslint.config.mjs" \
  --suppressions-location "$rules/eslint-suppressions.json" --pass-on-unpruned-suppressions

# Whether the styles of the templates compile is a unit test (TemplateStylesCompileTest).
echo "== Stylelint (mistakes in the SCSS and CSS)"
rules=.
[ -f stylelint.config.mjs ] || rules="$main"
node "$main/node_modules/stylelint/bin/stylelint.mjs" "src/**/*.{css,scss}" --max-warnings 0 \
  --config "$rules/stylelint.config.mjs"

# The PHP files the branch changed.
changed=()
while IFS= read -r file; do
  [ -f "$file" ] && changed+=("$file")
done < <(git diff --name-only --diff-filter=ACMR "origin/$base...HEAD" -- '*.php')

echo "== php -l (${#changed[@]} changed files)"
for file in "${changed[@]}"; do
  if ! out="$(php -l "$file" 2>&1)"; then
    echo "$out"
    exit 1
  fi
done

echo "== phpunit (Unit)"
vendor/bin/phpunit --testsuite Unit --no-progress --colors=never

# Without a database the integration tests are skipped, not failed: a skipped
# test fails the checks here, so a missing database cannot pass as green.
#
# The jobs share that one database, so one run of this suite at a time: a
# second run waits for the lock (a folder; one left by a run which died is
# taken over when it is fifteen minutes old: the suite takes two minutes, and
# with four jobs a run waits for three others).
echo "== phpunit (Integration)"
mkdir -p "$FACTORY/jobs"
lock="$FACTORY/jobs/.integration.lock"
until mkdir "$lock" 2>/dev/null; do
  if [ -n "$(find "$lock" -maxdepth 0 -mmin +15 2>/dev/null)" ]; then
    rmdir "$lock" 2>/dev/null || true
  fi
  sleep 2
done
held="$lock"
vendor/bin/phpunit --testsuite Integration --no-progress --colors=never --fail-on-skipped
held=""
rmdir "$lock" 2>/dev/null || true

# A mistake in the code style fails the checks, as in the CI.
if [ "${#changed[@]}" -gt 0 ]; then
  echo "== php-cs-fixer (dry run on the changed files)"
  vendor/bin/php-cs-fixer fix --dry-run --diff --using-cache=no --config=.php-cs-fixer.dist.php \
    --path-mode=intersection -- "${changed[@]}" || {
      echo "php-cs-fixer: the files above differ from the code style." >&2
      exit 1
    }

  # phpcs checks src and tests (phpcs.xml); a changed file elsewhere is not for it.
  styled=()
  for file in "${changed[@]}"; do
    case "$file" in src/* | tests/*) styled+=("$file") ;; esac
  done

  if [ "${#styled[@]}" -gt 0 ]; then
    echo "== phpcs (on the changed files)"
    vendor/bin/phpcs -q -- "${styled[@]}"
  fi
fi

# All files, not only the changed ones: a type which changes in one file can make a rule report another. Each run has an empty
# cache of its own, as in the CI: the default one is shared by all the runs on the computer, and of the other files it knows
# only the parents, interfaces and traits.
echo "== rector (the rules of rector.php, dry run)"
rector_tmp="$(mktemp -d)"
TMPDIR="$rector_tmp" TMP="$rector_tmp" TEMP="$rector_tmp" vendor/bin/rector process --dry-run --no-progress-bar || {
  echo "rector: make the changes above, or skip the rule for the file in rector.php with the reason." >&2
  exit 1
}
rm -rf "$rector_tmp"
rector_tmp=""

echo "== psalm (static and taint analysis)"
if ! wait "$psalm"; then
  cat "$psalm_log"
  exit 1
fi
psalm=""
rm -f "$psalm_log"

# Last, as it takes the longest: nothing above may fail first.
if [ "${FACTORY_CYPRESS:-0}" = "1" ]; then
  echo "== cypress (all specs except install)"
  python3 "$FACTORY/bin/site-cypress"
fi

echo "== checks passed"
