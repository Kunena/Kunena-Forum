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
 * The box to follow the topic is ticked for a member who follows the category, in both forms of the quick reply.
 */
final class QuickReplySubscribeTest extends UnitTestCase
{
    public function testBothFormsLookAtTheSubscriptionOfTheCategory(): void
    {
        $source = Files::read('src/site/template/aurelia/layouts/message/edit/quickreply.php');

        $this->assertSame(2, substr_count($source, 'name="subscribeMe"'));
        $this->assertSame(2, preg_match_all('/name="subscribeMe"[^\n]*\$category->getSubscribed\(\$me->userid\)/', $source));
    }
}
