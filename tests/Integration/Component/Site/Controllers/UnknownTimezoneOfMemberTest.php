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

namespace Kunena\Tests\Integration\Component\Site\Controllers;

use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Forum\Site\Controllers\TopicController;
use Kunena\Tests\Integration\Component\ControllerTestCase;

/**
 * A member whose account has a time zone which PHP does not know (an offset of Joomla 1.5, a zone which was removed): his profile page, which
 * shows his local time, was an error page for every visitor.
 */
final class UnknownTimezoneOfMemberTest extends ControllerTestCase
{
    protected array $siteConfig = ['offset' => 'Europe/Amsterdam'];

    protected function controller(): string
    {
        return TopicController::class;
    }

    public function testTheTimeOfTheMemberIsTheOneOfTheSite(): void
    {
        array_map($this->user(...), [10, 20, 30]);

        foreach ([20 => '5.5', 30 => 'Asia/Tokyo'] as $id => $zone) {
            $this->getDBDriver()->setQuery("UPDATE #__users SET params = '{\"timezone\":\"$zone\"}' WHERE id = $id")->execute();
        }

        // The accounts which another test has read.
        $this->replace(KunenaUserHelper::class, 'joomlaParams', []);
        $this->runTask('post', 10, [], 'wrong', 'site');

        $this->assertSame('Europe/Amsterdam', KunenaUserHelper::get(20)->getTime()->getTimezone()->getName());
        $this->assertSame('Asia/Tokyo', KunenaUserHelper::get(30)->getTime()->getTimezone()->getName());
    }
}
