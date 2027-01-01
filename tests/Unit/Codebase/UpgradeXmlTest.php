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
use SimpleXMLElement;

/**
 * The upgrade of an installed forum runs the version blocks of kunena.install.upgrade.xml (script.php, upgradeDatabase()), not the
 * update files of Joomla (the manifest has no schemas). So:
 * - the new tables and the mail templates of the update file of 8.0 must be in the block of 8.0 too: a forum upgraded from 7.x had
 *   none of the tables of 8.0 (drafts, reactions, bookmarks...), and deleting a message for good stopped halfway;
 * - every version block is a child of the upgrade: the block of 6.4.7 was inside the one of 6.4.5, so it never ran (the polls
 *   without an end date stayed NULL) and the upgrade reported its block as a failed action;
 * - the uninstall drops every table which the install makes.
 */
final class UpgradeXmlTest extends UnitTestCase
{
    private const string UPGRADE = 'src/admin/install/kunena.install.upgrade.xml';

    private const string UPDATE = 'src/admin/sql/updates/mysql/8.0.0-DEV.sql';

    private const string INSTALL = 'src/admin/sql/install/mysql/create_tables.utf8.sql';

    private const string UNINSTALL = 'src/admin/sql/uninstall/mysql/uninstall.mysql.utf8.sql';

    private static function normalise(string $sql): string
    {
        return rtrim(trim((string) preg_replace('/\s+/', ' ', $sql)), ';');
    }

    public function testTheNewTablesAndMailTemplatesOfTheUpdateFileAreInTheUpgradeOf8(): void
    {
        $xml    = new SimpleXMLElement(Files::read(self::UPGRADE));
        $blocks = $xml->xpath("//upgrade/version[@version='8.0.0-DEV']");

        $this->assertCount(1, $blocks);

        $queries = array_map(static fn ($query): string => self::normalise((string) $query), $blocks[0]->xpath('query'));
        $missing = [];

        // A semicolon in a text (the styles of the HTML of a mail) does not end the statement.
        preg_match_all("/(?:[^;']|'[^']*')+/", (string) preg_replace('/^--[^\n]*/m', '', Files::read(self::UPDATE)), $statements);

        foreach ($statements[0] as $statement) {
            $statement = self::normalise($statement);

            if (preg_match('/^(CREATE TABLE|INSERT)/i', $statement) && !\in_array($statement, $queries, true)) {
                $missing[] = substr($statement, 0, 80);
            }
        }

        $this->assertSame([], $missing);
    }

    /**
     * The columns which the install of 8.0 has and an upgraded forum lacked: the language of a category and of a topic (in the
     * install only: on a multilingual site the lists ended in an error, and the language of a topic was never saved), and the choice
     * of the age of a profile (the install of 7.1 missed it, and the step of 7.1.0-BETA2 runs only for older versions: every save
     * of a profile was an error). The block of 8.0 adds them (it runs on every upgrade to 8.0), and the update file too (the page
     * Database of Joomla and the update of a Git checkout read it).
     */
    public function testTheColumnsOfTheInstallWhichAnUpgradeLackedAreAdded(): void
    {
        $xml     = new SimpleXMLElement(Files::read(self::UPGRADE));
        $queries = implode("\n", array_map(static fn ($query): string => self::normalise((string) $query), $xml->xpath("//upgrade/version[@version='8.0.0-DEV']/query")));
        $update  = Files::read(self::UPDATE);
        $install = Files::read(self::INSTALL);

        foreach (['kunena_categories' => 'language', 'kunena_topics' => 'language', 'kunena_users' => 'displayAgeBirthdate'] as $table => $column) {
            $this->assertMatchesRegularExpression('/`' . $column . '`\s/', $install, "$table.$column is in the install");
            $this->assertMatchesRegularExpression('/ALTER TABLE `#__' . $table . '` ADD `' . $column . '` /', $queries, "$table.$column in the block of 8.0");
            $this->assertMatchesRegularExpression('/ALTER TABLE `#__' . $table . '` ADD COLUMN `' . $column . '` /', $update, "$table.$column in the update file");
        }

        $this->assertStringContainsString('ADD KEY `language` (`language`)', $queries);
        $this->assertStringContainsString('ALTER TABLE `#__kunena_topics` ADD INDEX `language` (`language`);', $update);
    }

    /**
     * The messages of a topic have a key in the order of the page of the topic (topic, state, time, id), which replaces the key of the
     * topic: the place of a message (KunenaMessageHelper::loadLocation()) and a page far in a big topic read every row of the topic.
     * A new forum has the key, and an upgrade (the block of 8.0 and the update file) adds it and removes the old one.
     */
    public function testTheMessagesHaveTheKeyOfTheOrderOfATopic(): void
    {
        $xml     = new SimpleXMLElement(Files::read(self::UPGRADE));
        $queries = implode("\n", array_map(static fn ($query): string => self::normalise((string) $query), $xml->xpath("//upgrade/version[@version='8.0.0-DEV']/query")));
        $update  = Files::read(self::UPDATE);
        $install = Files::read(self::INSTALL);

        $this->assertStringContainsString('KEY `thread_hold_time` (thread, hold, time, id, moved),', $install);
        $this->assertStringNotContainsString('KEY `thread` (thread),', $install);

        foreach ([$queries, $update] as $statements) {
            $this->assertStringContainsString('ALTER TABLE `#__kunena_messages` ADD INDEX `thread_hold_time` (`thread`, `hold`, `time`, `id`, `moved`)', $statements);
            $this->assertStringContainsString('ALTER TABLE `#__kunena_messages` DROP INDEX `thread`', $statements);
        }
    }

    /**
     * The other users of the address of a message are counted in the key (ip, userid) alone, which replaces the key of the address:
     * with the key of the address only, every message of the address was read for each topic page of the staff. A new forum has
     * the key, and an upgrade (the block of 8.0 and the update file) adds it and removes the old one.
     */
    public function testTheMessagesHaveTheKeyOfTheAddressAndTheUser(): void
    {
        $xml     = new SimpleXMLElement(Files::read(self::UPGRADE));
        $queries = implode("\n", array_map(static fn ($query): string => self::normalise((string) $query), $xml->xpath("//upgrade/version[@version='8.0.0-DEV']/query")));
        $update  = Files::read(self::UPDATE);
        $install = Files::read(self::INSTALL);

        $this->assertStringContainsString('KEY `ip_userid` (ip, userid),', $install);
        $this->assertStringNotContainsString('KEY `ip` (ip),' . "\n" . '    KEY `userid` (userid),' . "\n" . '    KEY `locked`', $install);

        foreach ([$queries, $update] as $statements) {
            $this->assertStringContainsString('ALTER TABLE `#__kunena_messages` ADD INDEX `ip_userid` (`ip`, `userid`)', $statements);
            $this->assertStringContainsString('ALTER TABLE `#__kunena_messages` DROP INDEX `ip`', $statements);
        }
    }

    /**
     * The recipients of a queued notification are kept in a mediumtext: a text holds 64 KB, about 530 recipients, so the notification
     * of a topic with more subscribers was not queued (nobody got it, the author got an error). A new forum has the type, and an upgrade
     * (the block of 8.0 and the update file) changes it.
     */
    public function testTheRecipientsOfAQueuedNotificationFitAMediumtext(): void
    {
        $xml     = new SimpleXMLElement(Files::read(self::UPGRADE));
        $queries = implode("\n", array_map(static fn ($query): string => self::normalise((string) $query), $xml->xpath("//upgrade/version[@version='8.0.0-DEV']/query")));
        $install = Files::read(self::INSTALL);

        $this->assertSame(1, preg_match('/CREATE TABLE IF NOT EXISTS `#__kunena_notifications_mailsqueue`(.*?);/s', $install, $table));
        $this->assertMatchesRegularExpression('/`emailListJson`\s+mediumtext NOT NULL/', $table[1]);
        $this->assertMatchesRegularExpression('/`sentusers`\s+mediumtext NOT NULL/', $table[1]);

        $alter = 'ALTER TABLE `#__kunena_notifications_mailsqueue` MODIFY `emailListJson` mediumtext NOT NULL, MODIFY `sentusers` mediumtext NOT NULL';

        $this->assertStringContainsString($alter, $queries);
        $this->assertStringContainsString($alter . ';', Files::read(self::UPDATE));
    }

    /**
     * The end of a poll is never NULL. The block of 6.4.7 which repairs the column never ran in 6.4 and 7.x, and a forum which comes
     * from 7.x is past it: the page Database of Joomla reported the column after the upgrade to 8.0. So the block of 8.0 and the update
     * file repeat it: first the values, then the column (which does not accept NULL any more).
     */
    public function testTheEndOfAPollIsNeverNullAfterTheUpgrade(): void
    {
        $xml     = new SimpleXMLElement(Files::read(self::UPGRADE));
        $queries = implode("\n", array_map(static fn ($query): string => self::normalise((string) $query) . ';', $xml->xpath("//upgrade/version[@version='8.0.0-DEV']/query")));

        // Both statements in one text: directly after each other, the UPDATE first.
        $statements = "UPDATE `#__kunena_polls` SET `polltimetolive` = '1000-01-01 00:00:00' WHERE `polltimetolive` IS NULL;\n"
            . "ALTER TABLE `#__kunena_polls` CHANGE `polltimetolive` `polltimetolive` DATETIME NOT NULL DEFAULT '1000-01-01 00:00:00';";

        $this->assertStringContainsString($statements, $queries, 'The block of 8.0');
        $this->assertStringContainsString($statements, Files::read(self::UPDATE), 'The update file');
        $this->assertMatchesRegularExpression("/`polltimetolive`\s+datetime NOT NULL DEFAULT '1000-01-01 00:00:00',/", Files::read(self::INSTALL));
    }

    /**
     * A new forum has the mail templates of the forum too, as the upgrade adds them: they were only in the update file and the block
     * of 8.0, so a new forum had none (Users > Mail Templates), and the option to use the mail templates did nothing.
     */
    public function testTheInstallHasTheMailTemplatesOfTheUpdate(): void
    {
        $rows = static function (string $file): array {
            preg_match_all('/INSERT IGNORE INTO `#__mail_templates`.*?\}\'\);/s', Files::read($file), $matches);

            return array_map([self::class, 'normalise'], $matches[0]);
        };

        $this->assertCount(7, $rows(self::UPDATE));
        $this->assertSame($rows(self::UPDATE), $rows(self::INSTALL));
    }

    public function testEveryVersionBlockIsAChildOfTheUpgrade(): void
    {
        $xml = new SimpleXMLElement(Files::read(self::UPGRADE));

        $this->assertSame([], array_map(static fn ($version): string => (string) $version['version'], $xml->xpath('//version/version')));
    }

    public function testTheUninstallDropsEveryTableOfTheInstall(): void
    {
        preg_match_all('/CREATE TABLE IF NOT EXISTS `#__(\w+)`/', Files::read(self::INSTALL), $created);
        preg_match_all('/DROP TABLE IF EXISTS `#__(\w+)`/', Files::read(self::UNINSTALL), $dropped);

        $this->assertSame([], array_values(array_diff($created[1], $dropped[1])));
    }

    /**
     * A text column which the upgrade to 8.0 adds or changes names its character set: the tables of a forum which began with 5.x have an old one, and
     * an emoji in the reason of a locked topic was an error there.
     */
    public function testATextColumnOf8NamesItsCharacterSet(): void
    {
        $xml     = new SimpleXMLElement(Files::read(self::UPGRADE));
        $queries = array_map(strval(...), $xml->xpath("//upgrade/version[starts-with(@version, '8.0.0')]/query"));
        $queries = array_merge($queries, explode("\n", Files::read(self::UPDATE)), explode("\n", Files::read('src/admin/sql/updates/mysql/8.0.0-RC2-DEV.sql')));
        $without = [];

        foreach ($queries as $query) {
            if (preg_match('/^\s*ALTER TABLE/', $query) && preg_match('/ varchar\(\d+\)(?! CHARACTER SET utf8mb4)/', $query)) {
                $without[] = trim($query);
            }
        }

        $this->assertSame([], $without);
    }
}
