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

use Kunena\Tests\Integration\DBTestInterface;
use Kunena\Tests\Integration\DBTestTrait;
use Kunena\Tests\Integration\IntegrationTestCase;
use Kunena\Tests\Unit\Support\Files;

/**
 * Kunena 2 to 4 kept the end of a poll without an end as a zero date. Kunena knows only 1000-01-01 as "no end": nobody could vote in such a poll
 * after the upgrade ("the poll has expired").
 */
final class PollsWithoutEndOfUpgradedForumTest extends IntegrationTestCase implements DBTestInterface
{
    use DBTestTrait;

    public function testAPollWithoutAnEndStaysOpen(): void
    {
        foreach ([1 => '0000-00-00 00:00:00', 2 => '1000-01-01 00:00:00', 3 => '2015-05-05 12:00:00'] as $id => $end) {
            $this->insertRow('#__kunena_polls', ['id' => $id, 'title' => 'Poll', 'threadid' => $id, 'polltimetolive' => $end]);
        }

        foreach (simplexml_load_string(Files::read('src/admin/install/kunena.install.upgrade.xml'))->xpath('//query') as $query) {
            if (str_starts_with(trim((string) $query), 'UPDATE `#__kunena_polls`')) {
                $this->getDBDriver()->setQuery((string) $query)->execute();
            }
        }

        $this->assertSame(
            ['1000-01-01 00:00:00', '1000-01-01 00:00:00', '2015-05-05 12:00:00'],
            array_column($this->fetchAll('SELECT polltimetolive FROM #__kunena_polls ORDER BY id'), 'polltimetolive'),
        );
    }

    /**
     * The title of a poll had 100 characters before Kunena 5.0.13, the forum lets a member type 150.
     */
    public function testTheTitleOfAPollGetsItsLength(): void
    {
        $this->getDBDriver()->setQuery('ALTER TABLE `#__kunena_polls` MODIFY `title` varchar(100) NOT NULL')->execute();

        try {
            foreach (simplexml_load_string(Files::read('src/admin/install/kunena.install.upgrade.xml'))->xpath('//query') as $query) {
                if (str_starts_with(trim((string) $query), 'ALTER TABLE `#__kunena_polls` MODIFY')) {
                    $this->getDBDriver()->setQuery((string) $query)->execute();
                }
            }

            $this->assertSame('varchar(150)', $this->fetchAll("SHOW COLUMNS FROM #__kunena_polls LIKE 'title'")[0]['Type']);
        } finally {
            $this->getDBDriver()->setQuery('ALTER TABLE `#__kunena_polls` MODIFY `title` varchar(150) NOT NULL')->execute();
        }
    }
}
