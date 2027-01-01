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

namespace Kunena\Tests\Integration\Libraries\Kunena\Forum\Topic;

use Joomla\CMS\Uri\Uri;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopic;
use Kunena\Forum\Site\Controllers\TopicController;
use Kunena\Tests\Integration\Component\ControllerTestCase;

/**
 * The links to the pages of a topic in the lists count the posts which the reader sees: a moderator missed the last page of a topic with
 * deleted or waiting posts.
 */
final class KunenaTopicPageLinksTest extends ControllerTestCase
{
    protected function controller(): string
    {
        return TopicController::class;
    }

    public function testThePagesAreTheOnesOfTheTopic(): void
    {
        $this->user(10);
        $topic = new class () extends KunenaTopic {
            public function getTotal($hold = null): int
            {
                return 21;
            }

            public function getUri($category = null, $action = null, $Itemid = 0): Uri
            {
                return new Uri('index.php?option=com_kunena&view=topic&id=1');
            }
        };
        $topic->posts = 20;

        $this->assertSame(2, (int) $topic->getPagination(null, 20, 3)->pagesTotal);
    }
}
