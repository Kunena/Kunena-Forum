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

namespace Kunena\Tests\Unit\Component\Site\Template\Aurelia;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * A list of posts without a post (new bookmarks, a quiet period) was an empty table.
 */
final class MessageListEmptyTest extends UnitTestCase
{
    public function testAnEmptyListSaysSo(): void
    {
        $code  = str_replace("\r\n", "\n", Files::read('src/site/template/aurelia/layouts/message/list/default.php'));
        $start = (int) strpos($code, 'if (empty($this->messages)) :');

        $this->assertGreaterThan(0, $start);
        $this->assertStringContainsString("Text::_('COM_KUNENA_NO_POSTS')", substr($code, $start, (int) strpos($code, 'else :', $start) - $start));
    }
}
