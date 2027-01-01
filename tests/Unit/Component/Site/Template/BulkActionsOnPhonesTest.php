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
 * The actions for the ticked topics and messages, and the link "More", are there on a phone: only the boxes to tick were.
 */
final class BulkActionsOnPhonesTest extends UnitTestCase
{
    public function testTheCellOfTheActionsIsNotHiddenOnSmallScreens(): void
    {
        foreach (['message/list', 'category/item', 'topic/list'] as $layout) {
            $source = Files::read('src/site/template/aurelia/layouts/' . $layout . '/default.php');
            $before = substr($source, 0, (int) strpos($source, 'form-select kchecktask'));
            $cell   = substr($before, (int) strrpos($before, '<td'));

            $this->assertStringStartsWith('<td colspan="', $cell, $layout);
            $this->assertStringNotContainsString('d-none', strtok($cell, "\n"), $layout);
        }
    }
}
