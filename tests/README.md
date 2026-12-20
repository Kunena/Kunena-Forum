# Tests of Kunena

The tests follow the layout of the tests of Joomla (`joomla/tests`): three layers, each in its own folder.

| Folder | What | Needs |
| --- | --- | --- |
| `Unit/` | PHPUnit tests of one class or file, no database. The folders mirror `src/` (`Libraries/Kunena/...` for `src/libraries/kunena/src`, `Component/Site` and `Component/Administrator` for the component, `Plugin/...`). `Codebase/`, `Features/` and `Language/` hold tests which look at all the files. | PHP (Joomla is optional) |
| `Integration/` | PHPUnit tests on a real MySQL database, with the tables made from the installer schema. | PHP, MySQL |
| `System/` | Cypress tests of the running forum (all pages, as guest, user and admin, and the features). | A Joomla site, Cypress |

## Run

```bash
composer install
composer test               # both PHPUnit suites
composer test:unit          # only the unit tests
composer test:integration   # only the integration tests
```

Without any setting the unit tests run with a small stand-in for the Joomla `Registry`, and the integration tests are skipped
(they say why). To run everything, point the tests at a Joomla installation:

```bash
KUNENA_TEST_JOOMLA=/path/to/joomla composer test
```

That loads the real framework of Joomla (as `tests/Unit/bootstrap.php` of Joomla does), and the integration tests use the
database server of that installation with the database `<its database>_phpunit` (made when it is not there; the database of the
site itself is never used). See `Integration/README.md` for other ways to give a database, and `System/README.md` for Cypress.

That Joomla does not have to be a site: `bash tests/link-joomla.sh /path/to/joomla` links the Kunena of this checkout into a Joomla
which is only unpacked, and the `KUNENA_TEST_DB_*` variables give the database. The CI does this for each PHP version
(`.github/workflows/main.yml`), so a unit test must not read the database of the Joomla it runs with: give it
`Support/EmptyDatabase.php` when the code reads something on its way.

## Where a new test goes

- A class of `src/libraries/kunena/src/Forum/Category/KunenaCategory.php` gets
  `tests/Unit/Libraries/Kunena/Forum/Category/KunenaCategoryTest.php`, namespace `Kunena\Tests\Unit\Libraries\Kunena\Forum\Category`.
- Extend `UnitTestCase` (helpers: `requireJoomla()`, `invoke()`, `bare()`); use `IntegrationTestCase` with `DBTestInterface` and
  `DBTestTrait` when the test needs the database. A test of the library which also needs an application, a configuration or a user
  extends `Integration/LibraryTestCase.php`, which puts everything back after the test.
- A script of the forum (`src/**/*.js`) gets its test in `tests/Js` (`npm run test:js`, Node only): `openPage(html, {options, server})`
  of `Js/support/page.mjs` is a page with the options of Joomla, the answers of the server and a clock of the test
  (`await page.wait(500)`), on the small DOM of `Js/support/dom.mjs`. That DOM draws nothing and knows only what the scripts use: it
  throws at a selector it does not know. `Js/support/ckeditor.mjs` stands in for the package `ckeditor5`.
- A bug which only shows in the browser gets a Cypress spec in `System/integration/...`.

## Cypress against the checkout

The Cypress tests (`System/`) need a Joomla site of their own with Kunena installed (the settings are in `cypress.config.js`:
site `localhost/tests`, database `tests`, the administrator `ci-admin`). Keep that site on the code of this checkout:

- Link the Kunena folders of the site to `src/` (as a development site does: `components/com_kunena` → `src/site`,
  `administrator/components/com_kunena` → `src/admin`, `libraries/kunena`, `media/kunena/core`, the plugins). Copy new files of
  `src/media/kunena/emoticons` (and the other media folders) into the site: they are not linked.
- Upgrade the database of the site after a new version of the schema (new tables and columns); a site on an older version fails in
  places which have nothing to do with the test.
- Opcache can keep an old compiled copy of a file which is reached through a link: reset it when a change seems to have no effect.
- Kunena keeps its options in its own cache (`administrator/cache/com_kunena_configuration`, shared by the site and the
  administrator). A change of `config.xml` (a new option) rebuilds the cached list by itself, but a direct change of the options
  in the database needs that cache cleared. The commands `cy.kunena_setOption()` and `cy.kunena_getOption()` change options in
  the database and clear that cache; Cypress must know the folder of the site:

```bash
KUNENA_CMS_PATH=E:/www/apache/htdocs/tests npx cypress run --config-file cypress.config.js --spec "tests/System/integration/**/com_kunena/**"
```

### What the test site looks like

Most new specs which fail, fail because they expect another site than this one:

- **Template:** Agora, inside Cassiopeia. For a test of Aurelia give the visitor the cookie `kunena_template`
  (`message-author-phone.cy.js`), or, when all visitors need it, `cy.kunena_setOption('template', 'aurelia')` and then
  `cy.task('deleteRelativePath', 'cache/com_kunena_template')`; put both back in `after()` (`agora-app-new-topics-tile.cy.js`).
- **Colours:** Agora follows the light or dark scheme of the device, and the browser of the tests is dark. A test of colours sets
  the scheme itself: `cy.get('#kunena').invoke('attr', 'data-bs-theme', 'light')`.
- **Compiled CSS:** Aurelia compiles its SCSS only when `media/kunena/cache/aurelia/css/kunena.css` is missing. A test of a new
  rule of Aurelia removes that file first, and again in `after()`.
- **Addresses:** search engine friendly addresses are on. `location.search` is empty, and a route has no `view=` or `task=` in its
  query: match a word of the path instead (`cy.intercept({ method: 'POST', url: /removeattachments/ })`). An `href` already has
  the folder of the site in it: `new URL(href, Cypress.config('baseUrl')).href` for a `cy.request()`, or the folder comes twice.
- **Debug is on:** an error page also prints the exceptions behind the first one, and a warning or deprecation of PHP on a page
  fails the test (the `afterEach` of `support/index.js`).
- **Database:** rows must fit their columns (`class_sfx` is a `varchar(20)`: a time stamp with a prefix is too long). Look at
  `src/admin/sql/install/mysql/create_tables.utf8.sql`. What `queryDB` inserts is removed after every test: insert it in
  `beforeEach()`.

And of Cypress itself:

- A `.then()` which runs `cy` commands returns `cy.wrap(value)`, never the plain value.
- Wait until a dialog or an editor is ready before using it: `shown.bs.modal` for a dialog of Bootstrap
  (`ckeditor-dialog-focus.cy.js`), `cy.editor_ready()` for the editor. A click on something still hidden or moving is lost.
- A form whose button is named `submit` has no `submit()`: click the button.
- After a save wait for the message of success, not for a change of the address: that check passes when the save failed too.
- A POST answered by `cy.intercept()` gets a redirect to a page of the site, not an empty page.

## The pictures of the documentation

The pictures in `docs/8.0/images` are made by Cypress specs too (`tests/System/docs`, run with `cypress.docs.config.js`): see
[docs/8.0/screenshots.md](../docs/8.0/screenshots.md). They use the same test site as the specs above, and put back what they change.
