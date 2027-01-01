<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Tests
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

declare(strict_types=1);

namespace Kunena\Tests\Integration\Libraries\Kunena\Install;

use Exception;
use FilesystemIterator;
use Joomla\Database\Exception\ExecutionFailureException;
use Kunena\Tests\Integration\DBTestInterface;
use Kunena\Tests\Integration\DBTestTrait;
use Kunena\Tests\Integration\IntegrationTestCase;
use Kunena\Tests\Integration\SchemaGenerator;
use PHPUnit\Framework\Attributes\DataProvider;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * The tables of the installer of Kunena (src/admin/sql/install/mysql/create_tables.utf8.sql) made in a real database: the tables and the
 * columns are what the file says, and the code only asks for tables which it has.
 */
final class KunenaSchemaTest extends IntegrationTestCase implements DBTestInterface
{
    use DBTestTrait;

    /**
     * Tables which the code names but neither the schema of the installer nor the install file of a plugin has (found by the first
     * run of this test). A new one fails; one which gets a table is taken out of the list.
     * - kunena_keywords: the class TableKunenaKeywords is for a table which is not made, and no code uses the class.
     * - kunena_configuration: the table of the configuration of a forum before Kunena 7.0. The upgrade of such a forum reads it
     *   (script.php, the step of 5.2.15) and the uninstall drops it; no installation makes it any more.
     */
    private const array KNOWN_NOT_IN_SCHEMA = ['kunena_keywords', 'kunena_configuration'];

    /**
     * The schema has the tables and the columns of a new installation (sql/install/mysql/create_tables.utf8.sql). It was behind:
     * no table of the karma, no deleted_time of the messages, status of the attachments, language and displayAgeBirthdate of the
     * users, sentusers of the mail queue, and still the table of the configuration, which no installation has since Kunena 7.0.
     * The tables of these tests were made from the schema, so the tests ran on other tables than a forum has.
     */
    public function testTheSchemaHasTheTablesAndColumnsOfANewInstallation(): void
    {
        $sql = (string) file_get_contents(\dirname(__DIR__, 5) . '/src/admin/sql/install/mysql/create_tables.utf8.sql');

        $this->assertGreaterThan(30, preg_match_all('/CREATE TABLE IF NOT EXISTS `#__(\w+)`\s*\((.*?)\n\)/s', $sql, $tables, PREG_SET_ORDER));

        $install = [];

        foreach ($tables as [, $name, $body]) {
            preg_match_all('/^\s*`(\w+)`\s/m', $body, $columns);
            $install[$name] = $columns[1];
        }

        $schema = [];

        foreach (simplexml_load_string((string) file_get_contents(\dirname(__DIR__, 5) . '/src/admin/sql/install/schema/install.xml'))->table as $table) {
            foreach ($table->field as $field) {
                $schema[(string) $table['name']][] = (string) $field['name'];
            }
        }

        $this->assertSame(array_keys($install), array_values(array_intersect(array_keys($install), array_keys($schema))), 'A table of the installation is not in the schema.');
        $this->assertSame([], array_values(array_diff(array_keys($schema), array_keys($install))), 'A table of the schema is in no installation.');

        foreach ($install as $name => $columns) {
            $sorted = $schema[$name];
            sort($columns);
            sort($sorted);

            $this->assertSame($columns, $sorted, "The columns of $name.");
        }
    }

    public static function tables(): array
    {
        $cases = [];

        foreach (array_keys(SchemaGenerator::tables()) as $name) {
            $cases[$name] = [$name];
        }

        return $cases;
    }

    public function testTheSchemaHasTheTablesOfTheForum(): void
    {
        $this->assertGreaterThanOrEqual(30, \count(SchemaGenerator::tables()));

        foreach (['kunena_messages', 'kunena_messages_text', 'kunena_topics', 'kunena_categories', 'kunena_aliases', 'kunena_announcement', 'kunena_user_topics', 'kunena_user_categories'] as $table) {
            $this->assertArrayHasKey($table, SchemaGenerator::tables());
        }
    }

    public function testEveryTableOfTheSchemaIsMade(): void
    {
        $db     = $this->getDBDriver();
        $tables = array_map(strtolower(...), $db->getTableList());

        foreach (array_keys(SchemaGenerator::tables()) as $name) {
            $this->assertContains(strtolower($db->getPrefix() . $name), $tables, "The table $name is not made.");
        }
    }

    #[DataProvider('tables')]
    public function testTheColumnsOfTheTable(string $name): void
    {
        $db       = $this->getDBDriver();
        $expected = SchemaGenerator::columns(SchemaGenerator::tables()[$name]);
        $columns  = array_column($this->fetchAll('SHOW COLUMNS FROM ' . $db->quoteName('#__' . $name)), 'Field');

        $this->assertSame($expected, $columns, "The columns of $name are not the columns of the schema.");
    }

    #[DataProvider('tables')]
    public function testThePrimaryKeyOfTheTable(string $name): void
    {
        $db       = $this->getDBDriver();
        $expected = SchemaGenerator::primaryKey(SchemaGenerator::tables()[$name]);
        $keys     = $this->fetchAll('SHOW KEYS FROM ' . $db->quoteName('#__' . $name) . " WHERE Key_name = 'PRIMARY'");

        usort($keys, static fn (array $a, array $b): int => (int) $a['Seq_in_index'] <=> (int) $b['Seq_in_index']);

        $this->assertSame($expected, array_column($keys, 'Column_name'), "The primary key of $name is not the primary key of the schema.");
    }

    public function testTheAliasIsTheKeyOfTheTableOfAliases(): void
    {
        $this->insertRow('#__kunena_aliases', ['alias' => 'general', 'type' => 'catid', 'item' => '2']);

        // The alias of a category is unique (the update of 7.2 makes it the primary key).
        $this->expectException(Exception::class);

        $this->insertRow('#__kunena_aliases', ['alias' => 'general', 'type' => 'catid', 'item' => '3']);
    }

    public function testAUserRatesATopicOnce(): void
    {
        $this->insertRow('#__kunena_rate', ['topic_id' => 7, 'userid' => 42, 'rate' => 4, 'time' => '2026-11-23 00:00:00']);

        // The key (topic_id, userid) keeps one rating of a user for a topic, also for two requests at the same time (7.2). A new
        // install had it, the schema of the installer did not: a table which the installer makes had no such key.
        $this->expectException(Exception::class);

        $this->insertRow('#__kunena_rate', ['topic_id' => 7, 'userid' => 42, 'rate' => 5, 'time' => '2026-11-23 00:00:01']);
    }

    public function testTheStartValuesOfTheSchemaAreUsed(): void
    {
        $this->insertRow('#__kunena_announcement', ['title' => 'Title', 'sdescription' => '', 'description' => '']);

        $row = $this->fetchAll('SELECT showdate, published, publish_up FROM ' . $this->getDBDriver()->quoteName('#__kunena_announcement'))[0];

        $this->assertSame('1', (string) $row['showdate']);
        $this->assertSame('0', (string) $row['published']);
        // The date which Kunena uses for "no date" (the code compares with it).
        $this->assertStringStartsWith('1000-01-01', (string) $row['publish_up']);
    }

    /**
     * The tables which a plugin makes with its own install file (the inbox, the reports).
     *
     * @return  string[]
     */
    private static function pluginTables(): array
    {
        $tables = [];

        foreach (glob(\dirname(__DIR__, 5) . '/src/plugins/*/sql/install.mysql.utf8.sql') ?: [] as $file) {
            if (preg_match_all('/CREATE TABLE(?: IF NOT EXISTS)?\s+`?#__(kunena_\w+)`?/i', (string) file_get_contents($file), $matches)) {
                $tables = array_merge($tables, $matches[1]);
            }
        }

        return $tables;
    }

    public function testTheCodeAsksOnlyForTablesOfTheSchema(): void
    {
        $named = [];
        $root  = str_replace('\\', '/', \dirname(__DIR__, 5) . '/src');

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
            $path = str_replace('\\', '/', $file->getPathname());

            // The updates of old versions name old tables, and the libraries of other projects are not ours.
            if (!str_ends_with($path, '.php') || str_contains($path, '/External/') || str_contains($path, '/install/sql/') || str_contains($path, '/Install/')) {
                continue;
            }

            foreach (explode("\n", (string) file_get_contents($path)) as $line) {
                // A comment can name a table (the docblock of a class): only the code counts.
                if (preg_match('/^\s*(\*|\/\/|\/\*|#)/', $line)) {
                    continue;
                }

                if (preg_match_all('/#__(kunena_\w+)/', $line, $matches)) {
                    foreach ($matches[1] as $table) {
                        $named[$table] = substr($path, \strlen($root) + 1);
                    }
                }
            }
        }

        $known   = array_merge(array_keys(SchemaGenerator::tables()), self::pluginTables(), self::KNOWN_NOT_IN_SCHEMA);
        $missing = array_diff(array_keys($named), $known);

        $this->assertNotEmpty($named);
        $this->assertSame([], array_values($missing), 'Tables which the code asks for and nothing makes: ' . implode(', ', $missing));
    }

    public function testTheListOfKnownMissingTablesIsStillTrue(): void
    {
        foreach (self::KNOWN_NOT_IN_SCHEMA as $table) {
            $this->assertArrayNotHasKey($table, SchemaGenerator::tables(), "$table is in the schema now: take it out of KNOWN_NOT_IN_SCHEMA.");
            $this->assertNotContains($table, self::pluginTables());
        }
    }

    /**
     * The database of the tests is as strict as Joomla makes the one of a site, also after a row of a test: a value which is too long is an error,
     * it was cut without a word.
     */
    public function testTheDatabaseIsAsStrictAsTheOneOfASite(): void
    {
        $this->insertRow('#__kunena_topics', ['id' => 1, 'category_id' => 2, 'subject' => 'Topic']);

        $mode = explode(',', (string) $this->getDBDriver()->setQuery('SELECT @@SESSION.sql_mode')->loadResult());
        $this->assertSame([], array_diff(['STRICT_TRANS_TABLES', 'ERROR_FOR_DIVISION_BY_ZERO', 'NO_ENGINE_SUBSTITUTION'], $mode));

        $this->expectException(ExecutionFailureException::class);
        $this->getDBDriver()->setQuery("UPDATE #__kunena_topics SET subject = REPEAT('x', 300)")->execute();
    }
}
