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
 * The button of the signed-in user lies over the last tab of the bar of phones: on the left in a language from right to left.
 */
final class PhoneMenuRightToLeftTest extends UnitTestCase
{
    public function testTheButtonAndItsMenuFollowTheDirectionOfTheLanguage(): void
    {
        $source = str_replace("\r\n", "\n", Files::read('src/site/template/agora/assets/scss/navigation.scss'));
        $start  = strpos($source, "  .agora-navbar:not(.agora-tonal-nav) .agora-navbar-end .klogout {\n    position: fixed;");
        $this->assertIsInt($start);
        $button = substr($source, $start, (int) strpos($source, 'overflow-y: auto;', $start) - $start);

        $this->assertStringContainsString('    inset-inline-end: calc(', $button);
        $this->assertStringContainsString('      inset-inline: auto 0;', $button);
        $this->assertDoesNotMatchRegularExpression('/^\s+(right|left|inset):/m', $button);
    }
}
