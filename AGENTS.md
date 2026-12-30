# Kunena

Kunena is a forum component for Joomla, written in PHP. This branch (`K8.0`) is Kunena 8.0: Joomla 6, PHP 8.4 or later.

## Layout

- `src/site`: the frontend component and the templates (`template/agora` is the default of a new install, `template/aurelia` the
  former default, both on Bootstrap 5; `template/system` holds the fallback layouts). In `src/site/src`: `Controller` has the
  display controllers of the pages and their parts (one folder each), `Controllers` the controllers of the actions (post,
  save, delete... in `TopicController`, `UserController`...), `Model` the models.
- `src/admin`: the backend component, the database schema (`sql/`, `install/`), the forms and the language files.
- `src/libraries/kunena/src`: the library, namespace `Kunena\Forum\Libraries` (forum objects, access, BBCode, uploads, email...).
- `src/plugins`: the plugins (`plg_kunena_*`, `plg_system_kunena`, ...). The integrations with Community Builder, JomSocial,
  EasyBlog and EasySocial are add-ons: `plugins/kunena` of the repository Kunena-Addons, with their tests.
- `tests`: `Unit` and `Integration` (PHPUnit), `System` (Cypress). Read `tests/README.md` before adding a test.
- `docs`: the documentation of the users and of the developers (`docs/templates`: the order in which overrides are searched,
  the module positions; `docs/development`: the plugin events, the upgrade to 8.0).
- `dictionaries`: the words of the spell checker of PhpStorm (Settings > Editor > Natural Languages > Spelling > Custom
  dictionaries): `joomla.dic` (Joomla and PHP), `kunena.dic` (Kunena), `kunena-legacy.dic` (misspelled names which stay: a
  language key or a field of the configuration, used by the translations and the sites). A typo in a text is fixed, not added.
- `tools/phpstorm-joomla-querybuilder-sql`: a plugin of PhpStorm 2026.3 which resolves the tables and columns of the Joomla
  query builder and of the `.sql` scripts (`#__`) against the database of a data source. Install `dist/*.jar` from disk;
  `python build.py` builds it with the `javac` of PhpStorm (its README). Use it until PhpStorm fixes
  [WI-86708](https://youtrack.jetbrains.com/issue/WI-86708) (the query builder methods of Joomla are no longer injected as
  SQL, a regression of WI-48688); then uninstall it and remove the folder.
- `build.xml` (Phing, `php build.php`): builds the install packages into `build/` (not in git). It replaces the tokens of the
  sources (`@kunenaversion@`, `@currentyear@`...): a file copied straight from `src/` into a site still has them.

## Set up a fresh checkout

```bash
composer install
```

`vendor/` is not in git, so a new checkout or worktree needs this once. There is no `.env` file to copy and nothing to build for
the PHP tests.

## Run it

Kunena has no dev server of its own. It runs inside a Joomla site whose Kunena folders are links to `src/` of one checkout
(`tests/README.md`, "Cypress against the checkout"). A git worktree is therefore not served by any site: a change in a worktree
is checked with the unit tests and by reading the code, not in a browser.

Never uninstall Kunena (nor run the specs of `tests/System/integration/install/`) on a site whose folders are links to a checkout:
Joomla deletes the folders of the component, which are the files of the checkout. Remove the links first. The same holds for an
add-on installed on a site through a link (junction) to its own repository: remove the link (`cmd //c rmdir <link>` removes only
the link), then uninstall.

## Validate

```bash
composer validate --no-check-all --strict
KUNENA_TEST_JOOMLA=/path/to/joomla vendor/bin/phpunit --testsuite Unit
vendor/bin/php-cs-fixer fix --dry-run --diff path/to/changed/File.php
vendor/bin/phpcs path/to/changed/File.php
vendor/bin/rector process --dry-run
```

- The unit tests need the framework of a Joomla installation in `KUNENA_TEST_JOOMLA`; without it some tests fail.
- `bash factory/checks.sh` runs these checks the way the software factory does (it reads `KUNENA_TEST_JOOMLA` from the
  environment or from `factory/checks.env`), plus `php -l` and phpcs on the PHP files the branch changed, Psalm, Rector, ESLint, Stylelint, the JavaScript tests and the `Integration` suite
  on the database `<database of that Joomla>_phpunit` (a skipped integration test fails the checks). A mistake in
  the code style fails the checks, as in the CI.
- The Cypress tests need a Joomla site. `bash factory/checks.sh` does not run them; the gate of the software factory does
  (`FACTORY_CYPRESS=1`): only the specs the branch adds or changes (none changed: no Cypress run), through
  `python3 factory/bin/site-cypress` (`--all` runs all specs except `install/`, by hand), which points the links of
  the site in `KUNENA_TEST_SITE` (`factory/checks.env`) at the job's worktree for the run and back afterwards. A test which also fails on the main checkout (the base branch) is listed and
  ignored: only a test the branch breaks fails the gate. The gate before the merge runs Cypress again only when the sync with
  the base branch changed the branch. A builder of the factory
  runs the specs of its branch the same way before it finishes. The database of the site is compared with the base branch first
  (`--check` does only that): a site which is behind is told to a person, and does not count as a failure. Outside the
  factory, run Cypress only when asked, and never the install specs. Run the specs of the change and of its feature, not all of
  them (a full run takes about 40 minutes).
- A Cypress spec's rows inserted with `cy.task('queryDB')` are deleted after every test (`cleanupDB` in the global `afterEach`
  of `tests/System/support/index.js`): insert them in `beforeEach`, not in `before()`, or the second test finds them gone. An
  `UPDATE` is not undone: restore it yourself.
- A spec or script which sends the tasks of the controllers as an administrator uses only ids which are no rows (text, `-1`,
  `99999999`), as `garbage-requests.cy.js` does: a real id deletes the data of the test site. Dump its database first.
- `npm run lint:js` runs ESLint on all JavaScript (four seconds; `npm install` once): mistakes only, no style
  (`eslint.config.mjs`). A name which another script defines goes into its globals. The unused variables of before ESLint are in
  `eslint-suppressions.json`: do not add to it, repair the new one. `npx` of a tool which is not in `node_modules/.bin`
  downloads it: use only what is there. `npm run test:js` checks the syntax of all scripts and runs the tests of the editor (no
  package of npm needed).
- `npm run lint:css` runs Stylelint on the SCSS and CSS (two seconds): mistakes only, no style (`stylelint.config.mjs`). It does
  not know variables and mixins: `TemplateStylesCompileTest` compiles Agora and Aurelia with the compiler of the forum.
- Never run `php-cs-fixer fix` without `--dry-run` on files you did not change.
- Rector (`rector.php`, half a minute) only reports: the CI and `factory/checks.sh` fail when one of its rules would still change
  a file. Make that change by hand, or skip the rule for the file in `rector.php` with the reason. Never run it without
  `--dry-run`. A checkout with `src/site/template/blue_eagle5` (not in git) gets reports about that template too.
- `phpcs.xml` is the ruleset of PHP_CodeSniffer (PSR-12 without the rules Joomla's names and files break); PhpStorm uses it as
  its "Custom" coding standard. `vendor/bin/phpcs` without a path checks `src` and `tests`; run `phpcbf` only on files you changed.

## Conventions

- New behaviour of a library class gets a unit test which mirrors its path (`tests/README.md`, "Where a new test goes").
- Every visible text is a language key (`Text::_('COM_KUNENA_...')`) with its English text in the `en-GB` `.ini` files: the
  frontend in `src/site/language` (`com_kunena.templates.ini` for the layouts, `kunena_tmpl_<template>.ini` for the keys of one
  template), the backend in `src/admin/language`. A key is defined once in all of them (`LanguageKeysOnceTest`: the last one
  wins), and a line with a wrong quote breaks the whole file for Joomla (`LanguageFilesTest`).
- Language freeze of 8.0 (since 2026-12-30): add no new language key on `K8.0`. Use an existing key which fits; a change which
  needs a new one waits for 8.1. Never write the text in the code instead.
- A change in a layout of one template usually needs the same change in the other templates.
- Commit messages are one line and start with the branch: `[K8.0] Keep recent uploads in the clean-up of pending attachments`.
  The titles of pull requests too. No `Co-Authored-By` line in a commit, no "Generated with" line in a pull request.
- Before a commit, fetch and merge the new commits of `origin/<branch>` (others push to it too). Push only when asked.
- The text files are stored with LF (`.gitattributes`): `.php`, `.js`, `.ini`, `.md`... An edit made on Windows must not write CRLF.

## Templates

- A page is `pages/<view>/<layout>/default.php` of a template. It runs a display controller (`$this->execute('Topic/Form/Create')`
  is `src/site/src/Controller/Topic/Form/Create/TopicFormCreateDisplay.php`), which loads the data in `before()` and renders the
  layout of its `$name` (`Topic/Edit`: `layouts/topic/edit/default.php`). A layout takes its parts with `subLayout()` (another
  layout) and `subRequest()` (another controller: `Widget/Menu`, `Widget/Login`).
- A layout is searched in the overrides of the site template first, then in Agora's chosen layout set, in the template itself
  (Agora), in Aurelia and in `system` (`docs/templates/README.md`; the set is `layoutsets/<set>`).

- Agora is a child of Aurelia (`protected mixed $default = ['aurelia']`): a page or layout which Agora does not have is
  Aurelia's. Every layout of Agora replaces one of Aurelia with the same path (`AgoraOptionsTest`), so a new piece of Agora
  goes into an existing layout (the tab bar of phones is in `layouts/widget/menubar/default.php`).
- Agora's SCSS (`assets/scss/agora.scss`) is compiled on the first request after a source of Agora or of Aurelia changed, into
  `media/kunena/cache/agora/css/kunena.css` of the site. There is no build step. `KunenaTemplate` adds the time of the file to
  the address of the CSS and the scripts (`?<mtime>`), so a changed file is fetched again: when a page shows an old style, check
  the compiled file of the site.
- Most of Agora's SCSS is nested in `#kunena.layout.agora`. The phone rules are in `mobile.scss` (below 768px), the bars and
  menus of small screens in `navigation.scss` (below 992px, the Bootstrap breakpoint `lg`).
- On phones the tables of the lists become blocks (`mobile.scss`): Bootstrap classes on a `<tr>` (`alert` of a highlighted
  topic) then take effect (margin, border, round corners) which a table row ignores.
- Kunena runs inside the site template of the site (Cassiopeia, or the site's own): its styles reach the forum too (shadows of
  the tabs of `.nav-tabs`). Check a change of the look under more than one site template.
- A page of the templates (`pages/*/*/default.php`) needs a whole site: a unit test of one reads its code
  (`tests/Unit/Component/Site/Template/`). `PageTestCoverageTest` wants every page opened by a Cypress spec.

## Things to know

- `KunenaCategoryHelper::get(0)` (and the other helpers' `get()` of an unknown id) returns an empty object, not `null`: check
  with `->exists()`, else an empty name ends up in the page (a breadcrumb "Forum › › New").
- A page's breadcrumb (`KunenaPage::addBreadcrumb()`) adds nothing when the active menu item is that same view and layout:
  test a page through an address without a menu item of its own too.
- PHP files run through links of the site to the checkout: opcache never checks again a file reached through a link, so the
  site keeps the old code after an edit. Put `<?php echo json_encode(opcache_reset());` in a file of the site's root, request
  it, delete it. A site with an installed copy of Kunena (not links) gets a change only by copying the file there.
- An add-on of a test site can be a link (junction) to its own git repository: an edit of the repository is live on the site
  at once, and a copy of the site's folder is no backup of it (git is). A change of its database still has to be applied by
  hand.
- To compare the speed of two versions, measure both on the same day on the same site: a change of the site (its other
  extensions, its HTML) makes an older measurement useless. Turn Kunena's profiler and Joomla's debug off: they add 230 to
  360 KB to each page.

## Software factory

`/factory pr <n>` takes over an open pull request instead: it is checked, reviewed and merged like a built one.
`/factory run` builds every open GitHub issue labeled `factory` through
intake → spec → build → gate → review → approve, one PR per issue. State is in
`factory/jobs/` (gitignored); `factory/bin/job` is its only writer. Checks:
`factory/checks.sh`. Dashboard: `python3 factory/bin/serve`, then
open http://localhost:8000/dashboard.html. Its buttons merge, reject and give
feedback through `factory/bin/job`; the server only answers this computer. "Notify me" uses
the browser, or a notification of Windows by the server where the browser refuses (the pane of the Claude app). Its
Lessons and usual times per station come from `factory/bin/stats`. "Start by itself" (off by default) lets the server
run `/factory run` in the background when an open issue has the label `factory` and no job; its output is in `factory/jobs/autostart.log`.

Each job works in its own git worktree, a full checkout of the repo at
`.worktrees/<job-id>` (gitignored). A tool run from the repo root that doesn't
read `.gitignore` sees those copies too; exclude `.worktrees/` in its config.

The scripts in `factory/bin` are Python and run on Windows and Linux; start them
as `python3 factory/bin/job ...`. On Windows the checks run in Git Bash.
Their tests are in `factory/tests`: `python3 -X utf8 -m unittest discover -s factory/tests`.
