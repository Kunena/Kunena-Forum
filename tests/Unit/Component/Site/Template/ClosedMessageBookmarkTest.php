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

namespace Kunena\Tests\Unit\Component\Site\Template;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The button of the bookmark is on the messages of a locked topic too: the task needs the right to read only.
 */
class ClosedMessageBookmarkTest extends UnitTestCase
{
    public function testAMessageWhichIsClosedHasTheButton(): void
    {
        $source = Files::read('src/site/template/aurelia/layouts/message/item/actions/default.php');

        $this->assertSame(2, preg_match_all('/echo \$this->message_closed; \?>(.*?)<\/div>/s', $source, $blocks));

        foreach ($blocks[1] as $block) {
            $this->assertStringContainsString('$this->messageButtons->get(\'bookmark\')', $block);
        }
    }
}
