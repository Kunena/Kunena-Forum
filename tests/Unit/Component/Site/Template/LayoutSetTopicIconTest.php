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
 * The icon which was chosen for a topic ("solved" is one) is shown by every layout set with a page or a row of its own.
 */
final class LayoutSetTopicIconTest extends UnitTestCase
{
    public function testEveryLayoutShowsTheChosenIcon(): void
    {
        foreach (['columns/layouts/topic/item', 'chat/layouts/topic/item', 'cards/layouts/topic/row', 'dense/layouts/topic/row'] as $layout) {
            $source = Files::read('src/site/template/agora/layoutsets/' . $layout . '/default.php');
            $this->assertStringContainsString('KunenaTemplate::getInstance()->getTopicIcon($', $source, $layout);
            $this->assertStringContainsString('use Kunena\Forum\Libraries\Template\KunenaTemplate;', $source, $layout);
        }
    }
}
