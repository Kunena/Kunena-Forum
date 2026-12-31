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

namespace Kunena\Tests\Unit\User;

use Kunena\Forum\Libraries\User\KunenaUser;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Forum\Site\Controller\Widget\Whoisonline\WidgetWhoisonlineDisplay;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * "Who is online" tells only the moderators about the members who hide that they are online: one with the status "Invisible" was in the list with
 * the name, and the members who do not show it were counted.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class WhoIsOnlineTest extends UnitTestCase
{
    private function widget(bool $moderator): object
    {
        require_once __DIR__ . '/fixtures/online_stubs.php';

        KunenaUserHelper::$me    = new KunenaUser('Me', 1, 0, $moderator);
        KunenaUserHelper::$users = [
            1 => new KunenaUser('Online', 1, 0),
            2 => new KunenaUser('Away', 1, 1),
            3 => new KunenaUser('Invisible', 1, 3),
            4 => new KunenaUser('Hidden', 0, 0),
        ];

        $widget = self::bare(WidgetWhoisonlineDisplay::class);
        self::invoke($widget, 'before');

        return $widget;
    }

    public function testAMemberDoesNotSeeThem(): void
    {
        $widget = $this->widget(false);

        $this->assertSame(['Away', 'Online'], array_keys($widget->onlineList));
        $this->assertSame([], $widget->hiddenList);
        $this->assertStringContainsString('<strong>2 </strong>', $widget->membersOnline);
        $this->assertStringContainsString('<strong> 4 </strong>', $widget->membersOnline);
    }

    public function testAModeratorSeesThemAsHidden(): void
    {
        $widget = $this->widget(true);

        $this->assertSame(['Away', 'Online'], array_keys($widget->onlineList));
        $this->assertSame(['Hidden', 'Invisible'], array_keys($widget->hiddenList));
        $this->assertStringContainsString('<strong>4 </strong>', $widget->membersOnline);
    }
}
