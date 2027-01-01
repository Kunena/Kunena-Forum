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
 * The buttons of the tabs of a profile name their own panel and only the active one is selected, in both templates: Aurelia gave
 * every button aria-controls="home" (no such panel) and aria-selected="true", so a screen reader announced every tab as selected.
 */
final class ProfileTabsAriaTest extends UnitTestCase
{
    public function testEveryTabNamesItsPanelAndOnlyTheActiveOneIsSelected(): void
    {
        foreach (['aurelia', 'agora'] as $template) {
            $source = Files::read("src/site/template/$template/layouts/user/item/default.php");

            $this->assertStringContainsString('aria-controls="<?php echo $name; ?>"', $source, $template);
            $this->assertStringContainsString('aria-selected="<?php echo $tab->active ? \'true\' : \'false\'; ?>"', $source, $template);
            $this->assertStringNotContainsString('aria-controls="home"', $source, $template);
        }
    }
}
