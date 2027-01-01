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

namespace Kunena\Tests\Integration\Libraries\Kunena\Log;

use Joomla\CMS\Date\Date;
use Kunena\Forum\Libraries\Log\KunenaLogFinder;
use Kunena\Tests\Integration\LibraryTestCase;

/**
 * The rows of the log between two moments (the filter of the log in the backend).
 */
final class KunenaLogFinderTest extends LibraryTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach ([1 => 1000, 2 => 2000, 3 => 3000] as $id => $time) {
            $this->insertRow('#__kunena_logs', ['id' => $id, 'type' => 1, 'user_id' => 20, 'category_id' => 0, 'topic_id' => 0, 'target_user' => 0, 'ip' => '', 'time' => $time, 'operation' => 'X', 'data' => '']);
        }
    }

    private function ids(?int $from, ?int $to): array
    {
        $date = static fn (?int $time): ?Date => $time === null ? null : new Date('@' . $time);

        return array_keys((new KunenaLogFinder())->filterByTime($date($from), $date($to))->order('id')->find()->all());
    }

    public function testTheTimeOfTheRows(): void
    {
        $this->assertSame([1, 2, 3], $this->ids(null, null));
        $this->assertSame([2, 3], $this->ids(1500, null));
        $this->assertSame([1, 2], $this->ids(null, 2000));
        $this->assertSame([2], $this->ids(1500, 2500));
        $this->assertSame([], $this->ids(4000, 5000));
    }
}
