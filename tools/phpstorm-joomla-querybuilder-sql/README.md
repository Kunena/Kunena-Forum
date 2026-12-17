# Joomla Query Builder SQL (PhpStorm plugin)

Injects SQL into the string arguments of the Joomla 4, 5 and 6 query builder, so that tables and columns resolve
against the project's data source. A workaround for
[WI-86708](https://youtrack.jetbrains.com/issue/WI-86708), a regression of
[WI-48688](https://youtrack.jetbrains.com/issue/WI-48688): the query builder support of the bundled Joomla! plugin
does not inject anything in PhpStorm 2026.3. Use it until PhpStorm fixes WI-86708, then uninstall it.

```php
$query = $db->createQuery()
    ->select($db->quoteName(['m.id', 'm.subject']))   // m.id, m.subject resolve to columns
    ->from($db->quoteName('#__kunena_messages', 'm'))  // #__ becomes the table prefix
    ->where($db->quoteName('m.hold') . ' = :hold');   // :hold becomes ?
```

## How it works

- Every string argument of `select()`, `from()`, `where()`, `andWhere()`, `orWhere()`, `whereIn()`, `having()`, the
  joins, `group()`, `order()`, `update()`, `set()`, `insert()`, `columns()`, `values()` and `delete()` gets SQL. The
  injected text is the whole statement built from every call on the same query (the fluent chain, and the other calls
  on the same `$query` variable in the function until it is assigned a new query), so aliases resolve.
- A call counts as a query call when it resolves to `Joomla\Database\DatabaseQuery`, `QueryInterface` or `JDatabaseQuery`
  (or a subclass), or when the query comes from `createQuery()` or `getQuery()`: `Factory::getContainer()->get()` is
  typed `mixed`.
- `$db->quoteName()` and `qn()` arguments are SQL names; values (`quote()`, variables, casts) become `?`.
- A query whose table is not a plain string (a variable, a subquery) is skipped: its columns could not resolve.
- `#__` is replaced by the table prefix: the override of the project (Tools | Joomla Query Builder: Set Table
  Prefix...), else `$dbprefix` of the `configuration.php` set in Settings | PHP | Frameworks | Joomla!, else of a
  `JConfig` class in the project, else `jos_`.

## SQL scripts

A `.sql` file that contains `#__` (the install, update and uninstall SQL of an extension) becomes a "Joomla SQL script":
the whole file is injected as SQL with every `#__` replaced by the same table prefix, so `` `#__kunena_categories` ``
resolves to `jos_kunena_categories`. Highlighting, completion, navigation and inspections work; the actions of a real
SQL file (Run, Attach console) do not, as such a script cannot run before its `#__` is replaced anyway. Other `.sql`
files stay plain SQL files. A file which gets its first `#__` switches when it is opened again.

## Requirements

Tables resolve only with a data source and an SQL resolution scope (Settings | Languages & Frameworks | SQL
Resolution Scopes) that points at the Joomla database.

## Build and install

```
python build.py "C:\Program Files\JetBrains\PhpStorm 2026.3.1"
```

It compiles against the jars of that PhpStorm with its own `javac` (no Gradle, nothing downloaded) and writes
`dist/joomla-querybuilder-sql-<version>.jar`. Install it with Settings | Plugins | ⚙ | Install Plugin from Disk, or copy
it into `%APPDATA%\JetBrains\PhpStorm2026.3\plugins`, then restart PhpStorm.

`plugin.xml` allows builds 263.* only (PhpStorm 2026.3): raise `until-build` and rebuild for a newer PhpStorm.
