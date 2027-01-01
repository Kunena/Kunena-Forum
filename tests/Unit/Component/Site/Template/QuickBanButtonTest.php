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
 * The ban button on the messages is there with both kinds of buttons of the template ("Show default actions"): without the menus the
 * warn button was shown, the ban button and its box were not, and the setting "Ban button on messages" did nothing.
 */
final class QuickBanButtonTest extends UnitTestCase
{
    public function testTheBanButtonIsShownWithAndWithoutTheMenus(): void
    {
        $source = Files::read('src/site/template/aurelia/layouts/message/item/actions/default.php');
        $parts  = explode('<?php if ($fullactions) : ?>', $source);

        $this->assertCount(2, $parts);
        $this->assertStringContainsString("echo \$this->messageButtons->get('ban')", $parts[0]);
        $this->assertStringContainsString("subLayout('Message/Item/Ban')", $parts[0]);
        $this->assertStringContainsString("echo \$this->messageButtons->get('ban_dropdown')", $parts[1]);
        $this->assertStringContainsString("subLayout('Message/Item/Ban')", $parts[1]);
    }
}
