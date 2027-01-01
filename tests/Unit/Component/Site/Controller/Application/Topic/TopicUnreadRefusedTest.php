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

namespace Kunena\Tests\Unit\Component\Site\Controller\Application\Topic;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The link to the first unread message of a topic which is gone, or which the visitor may not read, was an empty page: it goes to the
 * address of the topic, which tells why. (The page needs a whole site: its code is read.)
 */
final class TopicUnreadRefusedTest extends UnitTestCase
{
    public function testARefusedTopicGoesToItsOwnPage(): void
    {
        $source = Files::read('src/site/src/Controller/Application/Topic/Unread/TopicDisplay.php');

        $this->assertMatchesRegularExpression('/\} catch \(KunenaExceptionAuthorise\) \{.*view=topic&catid=/s', $source);
    }
}
