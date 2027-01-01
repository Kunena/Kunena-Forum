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
 * The buttons which need no right to reply (bookmark, thanks, accepted answer, delete) are on the messages of a topic which takes no more
 * replies too: each is made only for who may use it.
 */
final class ClosedMessageBookmarkTest extends UnitTestCase
{
    public function testAMessageWhichIsClosedHasTheButton(): void
    {
        $source = Files::read('src/site/template/aurelia/layouts/message/item/actions/default.php');

        $this->assertSame(2, preg_match_all('/echo \$this->message_closed; \?>(.*?)<\/div>/s', $source, $blocks));

        foreach ($blocks[1] as $block) {
            foreach (['bookmark', 'thankyou', 'unthankyou', 'answer', 'delete'] as $button) {
                $this->assertStringContainsString('$this->messageButtons->get(\'' . $button . "')", $block);
            }
        }
    }
}
