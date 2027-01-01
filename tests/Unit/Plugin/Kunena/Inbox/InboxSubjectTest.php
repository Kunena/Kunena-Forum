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

namespace Kunena\Tests\Unit\Plugin\Kunena\Inbox;

use Joomla\Input\Input;
use Kunena\Forum\Plugin\Kunena\Inbox\Extension\Inbox;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use ReflectionMethod;

/**
 * The subject of a private message is sent as it was typed: the filter of a string took a "<" for a tag, and cut the subject there.
 */
final class InboxSubjectTest extends UnitTestCase
{
    public function testTheSubjectIsSentAsItWasTyped(): void
    {
        $this->requireJoomla();
        $this->assertStringContainsString("InboxHelper::send(\$userid, \$toId, self::postedText(\$input, 'subject'),", Files::read('src/plugins/plg_kunena_inbox/src/Extension/Inbox.php'));

        require_once Files::path('src/plugins/plg_kunena_inbox/src/Extension/Inbox.php');
        $text = new ReflectionMethod(Inbox::class, 'postedText');

        foreach (['Price <5 euro', 'a < b', 'I <3 this', '<Tom>'] as $subject) {
            $this->assertSame($subject, $text->invoke(null, new Input(['subject' => $subject]), 'subject'));
        }

        $this->assertSame('', $text->invoke(null, new Input(['subject' => ['x']]), 'subject'));
    }
}
