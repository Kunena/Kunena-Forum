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

namespace Kunena\Tests\Unit\Component\Site\Controller;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * A reply which waits for its date (scheduled by its author, not held for review) has no button of the approval: the approval
 * refuses it, and it published the reply before the date which its author chose.
 */
final class ApproveButtonScheduledReplyTest extends UnitTestCase
{
    public function testAReplyWhichWaitsForItsDateHasNoApproveButton(): void
    {
        $source = str_replace("\r\n", "\n", Files::read('src/site/src/Controller/Message/Item/Actions/MessageItemActionsDisplay.php'));

        $this->assertStringContainsString('$waitsForItsDate = (int) $this->message->scheduled_time && !(int) $this->message->scheduled_review;', $source);
        $this->assertStringContainsString("if (\$this->message->hold == 1 && (int) \$this->message->getTopic()->hold < 2 && !\$waitsForItsDate) {", $source);
    }
}
