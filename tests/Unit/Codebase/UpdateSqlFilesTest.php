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

namespace Kunena\Tests\Unit\Codebase;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The update file of the version in development is named after the newest version block of the upgrade of the installer, so
 * that its name follows the version of the branch (8.0.0-RC2-DEV.sql on Kunena 8.0 RC2, not the name of 7.2 which it had before).
 */
final class UpdateSqlFilesTest extends UnitTestCase
{
    private const string UPGRADE = 'src/admin/install/kunena.install.upgrade.xml';

    private const string UPDATES = 'src/admin/sql/updates/mysql/';

    /**
     * The version after which the update file of Kunena 8.0 was named first.
     */
    private const string OLD_VERSION = '7.2.0';

    public function testTheNewestVersionOfTheUpgradeHasAnUpdateFile(): void
    {
        preg_match_all('/<version\s+version="([^"@]+)"/', Files::read(self::UPGRADE), $matches);
        $this->assertNotEmpty($matches[1], 'The upgrade of the installer has no named version block.');

        $newest = array_reduce(
            $matches[1],
            static fn (?string $carry, string $version): string => $carry === null || version_compare(strtolower($version), strtolower($carry), '>') ? $version : $carry,
        );

        $this->assertFileExists(Files::path(self::UPDATES . $newest . '.sql'), 'The newest version of the upgrade is ' . $newest . ': its update file is missing.');
    }

    public function testTheUpdateFileOfTheOldVersionNameIsGone(): void
    {
        $this->assertFileDoesNotExist(Files::path(self::UPDATES . self::OLD_VERSION . '-DEV.sql'));
    }

    /**
     * The Database page of the Joomla installer checks the tables with these files. It reads the table name of a CREATE TABLE up to
     * the next space, so with the bracket on the next line the name is "table(" and the page reports a table which is there as
     * missing.
     */
    public function testTheBracketOfACreateTableIsOnTheLineOfTheTableName(): void
    {
        $wrong = [];

        foreach (glob(Files::path(self::UPDATES) . '*.sql') ?: [] as $file) {
            $sql = str_replace("\r\n", "\n", (string) file_get_contents($file));

            if (preg_match('/CREATE TABLE[^;(]*\n\s*\(/i', $sql)) {
                $wrong[] = basename($file);
            }
        }

        $this->assertSame([], $wrong, 'A CREATE TABLE has its bracket on a new line in: ' . implode(', ', $wrong));
    }

    /**
     * The Database page of Joomla only checks (and its Fix button only adds) a column when the statement says ADD COLUMN: with
     * "ADD `column`" it skips the statement, and a column which is missing stays unnoticed.
     */
    public function testAColumnIsAddedWithTheWordColumn(): void
    {
        $wrong = [];

        foreach (glob(Files::path(self::UPDATES) . '*.sql') ?: [] as $file) {
            foreach (explode("\n", str_replace("\r\n", "\n", (string) file_get_contents($file))) as $line) {
                // The columns of the social websites which are gone again are left as they were (see the comment in that file).
                if (preg_match('/^ALTER TABLE `#__\w+` ADD `/', $line) && !preg_match('/`(?:pinterest|reddit)`/', $line)) {
                    $wrong[] = basename($file) . ': ' . substr($line, 0, 80);
                }
            }
        }

        $this->assertSame([], $wrong, "These statements add a column without the word COLUMN:\n" . implode("\n", $wrong));
    }

    /**
     * The install file of the first versions of 6.x made the title and the image of a rank 250 characters, the schema and the
     * upgrade of 5.x say 255. The sites with 250 are widened by the upgrade of the installer; the update file has the same
     * statements, so that the Database page of Joomla can repair them with its Fix button (its check of 6.0.0-BETA1 renames a
     * column which is gone and can not be run again).
     */
    public function testTheColumnsOfARankAreWidenedWhereverTheyWereMadeNarrow(): void
    {
        $statements = [
            "ALTER TABLE `#__kunena_ranks` MODIFY `rankTitle` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT ''",
            "ALTER TABLE `#__kunena_ranks` MODIFY `rankImage` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL",
        ];

        $queries = [];

        foreach (simplexml_load_string(Files::read(self::UPGRADE))->upgrade[0]->version as $version) {
            if ((string) $version['version'] === '8.0.0-DEV') {
                foreach ($version->query as $query) {
                    $queries[] = trim((string) $query);
                }
            }
        }

        $update = Files::read(self::UPDATES . '8.0.0-DEV.sql');
        $create = Files::read('src/admin/sql/install/mysql/create_tables.utf8.sql');

        foreach ($statements as $statement) {
            $this->assertContains($statement, $queries, 'The block 8.0.0-DEV of the upgrade does not widen: ' . $statement);
            $this->assertStringContainsString($statement . ';', $update);
        }

        $this->assertMatchesRegularExpression('/`rankTitle`\s+varchar\(255\)/', $create);
        $this->assertMatchesRegularExpression('/`rankImage`\s+varchar\(255\)/', $create);
    }

    /**
     * The rank of a user holds the id of every rank (mediumint): it was a tinyint, so a rank with an id above 127 could not be given.
     */
    public function testTheRankOfAUserHoldsEveryIdOfARank(): void
    {
        $statement = "ALTER TABLE `#__kunena_users` MODIFY `rank` mediumint NOT NULL default '0'";
        $block     = simplexml_load_string(Files::read(self::UPGRADE))->xpath('//version[@version="8.0.0-RC2-DEV"]/query');

        $this->assertMatchesRegularExpression("/`rank`\s+mediumint\s+NOT NULL default '0'/", Files::read('src/admin/sql/install/mysql/create_tables.utf8.sql'));
        $this->assertStringContainsString($statement . ';', Files::read(self::UPDATES . '8.0.0-RC2-DEV.sql'));
        $this->assertContains($statement, array_map(static fn ($query): string => trim((string) $query), $block));
    }

    /**
     * The icon set of a new category is "default": so says the schema, and 7.0.10 and 7.0.11 made the table so. The install of 8.0
     * had no default, so a new forum and an upgraded one had another table.
     */
    public function testTheIconSetOfACategoryHasTheSameDefaultEverywhere(): void
    {
        $statement = "ALTER TABLE `#__kunena_categories` MODIFY `iconset` varchar(191) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'default'";
        $block     = simplexml_load_string(Files::read(self::UPGRADE))->xpath('//version[@version="8.0.0-DEV"]/query');

        $this->assertMatchesRegularExpression("/`iconset`\s+varchar\(191\) NULL\s+DEFAULT 'default',/", Files::read('src/admin/sql/install/mysql/create_tables.utf8.sql'));
        $this->assertContains($statement, array_map(static fn ($query): string => trim((string) $query), $block));
        $this->assertStringContainsString($statement . ';', Files::read(self::UPDATES . '8.0.0-DEV.sql'));
    }

    /**
     * MariaDB does not know the collations utf8mb4_0900 of MySQL 8 before 11.4.5: the Fix button of the Database page of Joomla could
     * not repair the params of the topics there.
     */
    public function testNoUpdateFileUsesACollationWhichMariaDbDoesNotKnow(): void
    {
        $wrong = [];

        foreach (glob(Files::path(self::UPDATES) . '*.sql') ?: [] as $file) {
            if (stripos((string) file_get_contents($file), 'utf8mb4_0900') !== false) {
                $wrong[] = basename($file);
            }
        }

        $this->assertSame([], $wrong, 'A collation utf8mb4_0900 is used in: ' . implode(', ', $wrong));
        $this->assertStringContainsString(
            'ALTER TABLE `#__kunena_topics` CHANGE `params` `params` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL;',
            Files::read(self::UPDATES . '6.0.0-BETA1-DEV.sql'),
        );
    }

    /**
     * The step of 6.2.4 took the NOT NULL of the params of a topic away. First the values which are NULL, then the column: the other
     * way round the ALTER TABLE is an error.
     */
    public function testTheParamsOfATopicAreRepairedByTheUpgrade(): void
    {
        $statements = [
            "UPDATE `#__kunena_topics` SET `params` = '' WHERE `params` IS NULL",
            'ALTER TABLE `#__kunena_topics` MODIFY `params` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL',
        ];

        $block   = simplexml_load_string(Files::read(self::UPGRADE))->xpath('//version[@version="8.0.0-RC2-DEV"]/query');
        $queries = array_map(static fn ($query): string => trim((string) $query), $block);

        $this->assertSame($statements, array_values(array_intersect($queries, $statements)));
        $this->assertStringContainsString(implode(";\n", $statements) . ';', Files::read(self::UPDATES . '8.0.0-RC2-DEV.sql'));
    }

    /**
     * Kunena runs its own updates: the manifest must not make Joomla run the update files as well. Joomla lists Kunena on its Database
     * page through the row of #__schemas which the installer script writes.
     */
    public function testJoomlaDoesNotRunTheUpdateFilesButTheInstallerScriptRecordsTheSchema(): void
    {
        $manifest = Files::read('src/admin/kunena.xml');
        $script   = Files::read('src/admin/script.php');

        $this->assertStringNotContainsString('<schemas>', $manifest);
        $this->assertStringContainsString('$this->setSchemaVersion();', $script);
        $this->assertStringContainsString("'#__schemas'", $script);
    }
}
