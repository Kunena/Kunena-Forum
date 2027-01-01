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

namespace Kunena\Tests\Integration\Libraries\Kunena\Forum\Message;

use Kunena\Forum\Libraries\Forum\Message\KunenaMessageLock;
use Kunena\Tests\Integration\DBTestInterface;
use Kunena\Tests\Integration\DBTestTrait;
use Kunena\Tests\Integration\IntegrationTestCase;

/**
 * A post which goes to the trash has the time of it from the first query on: the task which empties the trash deletes a post without one.
 */
final class KunenaMessageLockTrashTimeTest extends IntegrationTestCase implements DBTestInterface
{
    use DBTestTrait;

    public function getSchemasToLoad(): array
    {
        return ['kunena'];
    }

    private function take(int $from, int $to): int
    {
        KunenaMessageLock::takeHold($this->getDBDriver(), '#__kunena_messages', 1, $from, $to);

        return (int) $this->fetchAll('SELECT deleted_time FROM #__kunena_messages WHERE id = 1')[0]['deleted_time'];
    }

    public function testThePostHasTheTimeOfTheTrashAtOnce(): void
    {
        $this->insertRow('#__kunena_messages', ['id' => 1, 'thread' => 1, 'catid' => 2, 'time' => 1000, 'hold' => 0]);

        $this->assertGreaterThanOrEqual(time() - 60, $this->take(0, 2));
        $this->getDBDriver()->setQuery('UPDATE #__kunena_messages SET deleted_time = 5000')->execute();
        $this->assertSame(5000, $this->take(2, 3), 'In the trash already: its time stays.');
        $this->assertSame(0, $this->take(3, 0));
    }
}
