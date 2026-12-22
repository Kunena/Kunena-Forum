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

namespace Kunena\Tests\Unit\Component\Site\Template\Aurelia;

use Kunena\Tests\Unit\UnitTestCase;
use KunenaTemplateAurelia;

/**
 * The style sheet of Bootstrap is not loaded a second time on Cassiopeia (or a child of it), which has Bootstrap in its own: the
 * forum loaded 227 KB more on every page, and the rules of the second copy took the colours of the template.
 */
class AureliaBootstrapCssTest extends UnitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->requireJoomla();

        require_once \dirname(__DIR__, 6) . '/src/site/template/aurelia/template.php';
    }

    public function testCassiopeiaAndItsChildrenHaveBootstrap(): void
    {
        $this->assertTrue(KunenaTemplateAurelia::siteTemplateHasBootstrap((object) ['template' => 'cassiopeia', 'parent' => '']));
        $this->assertTrue(KunenaTemplateAurelia::siteTemplateHasBootstrap((object) ['template' => 'cassiopeia_mine', 'parent' => 'cassiopeia']));
    }

    public function testAnotherTemplateGetsTheStyleSheetOfJoomla(): void
    {
        $this->assertFalse(KunenaTemplateAurelia::siteTemplateHasBootstrap((object) ['template' => 'helix', 'parent' => '']));
        $this->assertFalse(KunenaTemplateAurelia::siteTemplateHasBootstrap((object) ['template' => 'mine']));
        $this->assertFalse(KunenaTemplateAurelia::siteTemplateHasBootstrap(null));
    }
}
