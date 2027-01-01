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

namespace Kunena\Tests\Unit\Libraries\Kunena\Forum\Message;

use Kunena\Forum\Libraries\Forum\Message\KunenaMessageHelper;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The topics of the posts of no users are no topics: the method gave nothing (null), and the list of the topics of the moderators
 * went through it with foreach ("foreach() argument must be of type array|object").
 */
final class KunenaMessageHelperMessagesFromUsersTest extends UnitTestCase
{
    public function testNoUsersAreNoTopics(): void
    {
        $this->requireJoomla();

        $this->assertSame([], KunenaMessageHelper::getMessagesFromUsers([]));
    }
}
