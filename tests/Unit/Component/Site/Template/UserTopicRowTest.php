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

namespace Kunena\Tests\Unit\Component\Site\Template;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The row of a topic in the lists of a member (favorites, subscriptions, followed topics) names its author and has its tags, as in the other lists.
 */
final class UserTopicRowTest extends UnitTestCase
{
    public function testTheRowHasTheAuthorAndTheTags(): void
    {
        $source = Files::read('src/site/template/aurelia/layouts/topic/row/user.php');

        $this->assertStringContainsString('$topic->getAuthor()->getLink(', $source);
        $this->assertStringContainsString('KunenaTopicTags::render((int) $topic->id', $source);
        $this->assertStringContainsString('use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicTags;', $source);
    }
}
