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

namespace Kunena\Tests\Integration\Component\Administrator\Install;

use Joomla\CMS\Schema\ChangeItem;
use Kunena\Tests\Integration\DBTestInterface;
use Kunena\Tests\Integration\DBTestTrait;
use Kunena\Tests\Integration\IntegrationTestCase;
use Kunena\Tests\Unit\Support\Files;

/**
 * A forum which began with Kunena 5.1 or 5.2 kept two old defaults: "0" as the status message of every member, which 8.0 shows, and the zero
 * date for the lock of a category, which the Database page of Joomla reports.
 */
final class ColumnDefaultsOfUpgradedForumTest extends IntegrationTestCase implements DBTestInterface
{
    use DBTestTrait;

    /**
     * The statements of the upgrade to 8.0 for a column.
     */
    private function upgrade(string $column): void
    {
        foreach (simplexml_load_string(Files::read('src/admin/install/kunena.install.upgrade.xml'))->xpath('//version[@version="8.0.0-RC2-DEV"]/query') as $query) {
            if (str_contains((string) $query, "`$column`")) {
                $this->sql((string) $query);
            }
        }
    }

    private function sql(string $query): void
    {
        $this->getDBDriver()->setQuery($query)->execute();
    }

    private function columnOf(string $table, string $column): array
    {
        return $this->getDBDriver()->setQuery("SHOW FULL COLUMNS FROM `$table` LIKE '$column'")->loadAssoc();
    }

    public function testNobodyHasAZeroAsStatus(): void
    {
        $new = $this->columnOf('#__kunena_users', 'status_text');

        try {
            $this->sql("ALTER TABLE `#__kunena_users` MODIFY `status_text` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT '0'");

            foreach ([1 => '0', 2 => null, 3 => '10 days off', 4 => str_repeat('é', 200)] as $id => $text) {
                $this->insertRow('#__kunena_users', ['userid' => $id, 'status_text' => $text]);
            }

            $this->upgrade('status_text');

            $this->assertSame(
                ['', '', '10 days off', str_repeat('é', 191)],
                array_column($this->fetchAll('SELECT status_text FROM #__kunena_users ORDER BY userid'), 'status_text'),
            );
            $this->assertSame($new, $this->columnOf('#__kunena_users', 'status_text'));
        } finally {
            $this->sql('DELETE FROM `#__kunena_users`');
            $this->sql("ALTER TABLE `#__kunena_users` MODIFY `status_text` varchar(191) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT ''");
        }
    }

    public function testTheDatabasePageHasNoErrorForTheLockOfACategory(): void
    {
        $file = 'src/admin/sql/updates/mysql/6.0.0-BETA1-DEV.sql';
        $this->assertSame(1, preg_match('/^ALTER TABLE `#__kunena_categories` CHANGE `checked_out_time` .*;$/m', Files::read($file), $match));

        try {
            $this->sql("ALTER TABLE `#__kunena_categories` MODIFY `checked_out_time` datetime NOT NULL DEFAULT '2000-01-01 00:00:00'");
            $this->assertSame(-2, ChangeItem::getInstance($this->getDBDriver(), $file, $match[0])->check());

            $this->upgrade('checked_out_time');

            $this->assertSame(1, ChangeItem::getInstance($this->getDBDriver(), $file, $match[0])->check());
        } finally {
            $this->sql("ALTER TABLE `#__kunena_categories` MODIFY `checked_out_time` datetime NOT NULL DEFAULT '1000-01-01 00:00:00'");
        }
    }
}
