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
 * The step of 6.2.4 took the NOT NULL of the params of a topic away. The Database page of Joomla reported the column, and its repair asked for a
 * collation which MariaDB does not know before 11.4.5.
 */
final class TopicParamsOfUpgradedForumTest extends IntegrationTestCase implements DBTestInterface
{
    use DBTestTrait;

    public function testTheUpgradeRepairsTheColumn(): void
    {
        $this->makeNullable();

        try {
            $this->insertRow('#__kunena_topics', ['id' => 1, 'params' => null]);
            $this->insertRow('#__kunena_topics', ['id' => 2, 'params' => '{"a":"é"}']);

            $this->runUpgrade();

            $this->assertSame(['NO', 'utf8mb4_unicode_ci'], [$this->column()['Null'], $this->column()['Collation']]);
            $this->assertSame(['', '{"a":"é"}'], $this->params());
        } finally {
            $this->restore();
        }
    }

    public function testTheUpgradeLeavesACorrectColumnAsItIs(): void
    {
        $this->insertRow('#__kunena_topics', ['id' => 1, 'params' => '']);
        $this->insertRow('#__kunena_topics', ['id' => 2, 'params' => '{"a":"é"}']);

        $before = $this->column();

        try {
            $this->runUpgrade();

            $this->assertSame($before, $this->column());
            $this->assertSame(['', '{"a":"é"}'], $this->params());
        } finally {
            $this->restore();
        }
    }

    public function testTheDatabasePageRepairsTheColumn(): void
    {
        $file = 'src/admin/sql/updates/mysql/6.0.0-BETA1-DEV.sql';

        $this->assertSame(1, preg_match('/^ALTER TABLE `#__kunena_topics` CHANGE `params` .*;$/m', Files::read($file), $match));

        $this->makeNullable();

        try {
            $this->insertRow('#__kunena_topics', ['id' => 1, 'params' => '{"a":"é"}']);

            $item = ChangeItem::getInstance($this->getDBDriver(), $file, $match[0]);

            $this->assertSame(-2, $item->check());

            $item->fix();

            // Joomla sets the status to 1 when the query did not fail: only a new check reads the column.
            $this->assertSame(1, $item->check());
            $this->assertSame('utf8mb4_unicode_ci', $this->column()['Collation']);
            $this->assertSame(['{"a":"é"}'], $this->params());
        } finally {
            $this->restore();
        }
    }

    /**
     * The statement of the step of 6.2.4.
     */
    private function makeNullable(): void
    {
        $this->getDBDriver()->setQuery('ALTER TABLE `#__kunena_topics` CHANGE `params` `params` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci')->execute();
    }

    /**
     * The tables are made once for all tests. A row with NULL would be an error of the ALTER TABLE.
     */
    private function restore(): void
    {
        $this->getDBDriver()->setQuery('DELETE FROM `#__kunena_topics`')->execute();
        $this->getDBDriver()->setQuery('ALTER TABLE `#__kunena_topics` MODIFY `params` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL')->execute();
    }

    private function runUpgrade(): void
    {
        $block   = simplexml_load_string(Files::read('src/admin/install/kunena.install.upgrade.xml'))->xpath('//version[@version="8.0.0-RC2-DEV"]/query');
        $queries = array_filter(
            array_map(static fn ($query): string => trim((string) $query), $block),
            static fn (string $query): bool => str_contains($query, '`#__kunena_topics`') && str_contains($query, '`params`'),
        );

        $this->assertCount(2, $queries);

        foreach ($queries as $query) {
            $this->getDBDriver()->setQuery($query)->execute();
        }
    }

    private function column(): array
    {
        return $this->fetchAll("SHOW FULL COLUMNS FROM `#__kunena_topics` LIKE 'params'")[0];
    }

    private function params(): array
    {
        return array_column($this->fetchAll('SELECT `params` FROM `#__kunena_topics` ORDER BY `id`'), 'params');
    }
}
