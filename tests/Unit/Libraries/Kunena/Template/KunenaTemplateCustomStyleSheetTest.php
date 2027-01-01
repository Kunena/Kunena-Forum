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

namespace Kunena\Tests\Unit\Libraries\Kunena\Template;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The own styles of the site (custom.scss) are on the page after those of the forum. Joomla keeps a style sheet where it was added
 * first: compiling it added kunena-custom.css too, before kunena.css, and the own styles of the site lost.
 */
final class KunenaTemplateCustomStyleSheetTest extends UnitTestCase
{
    public function testCompilingTheOwnStylesDoesNotAddThemToThePage(): void
    {
        $library = Files::read('src/libraries/kunena/src/Template/KunenaTemplate.php');

        $this->assertSame(1, preg_match('/function createCacheDir\(\).*?\n    \}\n/s', $library, $method));
        $this->assertStringContainsString("compileScss('assets/scss/custom.scss', 'kunena-custom.css')", $method[0]);
        $this->assertStringNotContainsString('$this->addStyleSheet(', $method[0]);
    }

    public function testAureliaAddsTheOwnStylesAfterItsStyleSheet(): void
    {
        $template = Files::read('src/site/template/aurelia/template.php');

        $this->assertSame(1, substr_count($template, "addStyleSheet('kunena-custom.css')"));
        $this->assertLessThan(strpos($template, "addStyleSheet('kunena-custom.css')"), strpos($template, "addStyleSheet('kunena.css')"));
    }
}
