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

namespace Kunena\Tests\Unit\Template;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * Aurelia looks at every page whether its style sheet is missing or older than its SCSS (compileScss() compares the times). It did so
 * only when the folder of the cache was missing: an updated forum kept its old style sheet, and a forum whose cache was cleared (the
 * folder is made again, empty) had none.
 */
class AureliaStyleSheetCompiledTest extends UnitTestCase
{
    public function testTheStyleSheetIsCheckedAtEveryPage(): void
    {
        $source = Files::read('src/site/template/aurelia/template.php');

        // At the first level of the method, not inside a condition.
        $this->assertMatchesRegularExpression('/^ {8}\$this->createCacheDir\(\);$/m', $source);
        $this->assertLessThan(strpos($source, "addStyleSheet('kunena.css')"), strpos($source, '$this->createCacheDir();'));
    }

    /**
     * The own styles of the site are after those of the forum. Joomla keeps a style sheet where it was added first: compiling it added
     * kunena-custom.css too, before kunena.css, and the own styles of the site lost.
     */
    public function testTheOwnStylesOfTheSiteAreAfterTheStyleSheet(): void
    {
        $template = Files::read('src/site/template/aurelia/template.php');
        $library  = Files::read('src/libraries/kunena/src/Template/KunenaTemplate.php');

        $this->assertLessThan(strpos($template, "addStyleSheet('kunena-custom.css')"), strpos($template, "addStyleSheet('kunena.css')"));
        $this->assertSame(1, preg_match('/function createCacheDir\(\).*?\n    \}\n/s', $library, $method));
        $this->assertStringContainsString("compileScss('assets/scss/custom.scss', 'kunena-custom.css')", $method[0]);
        $this->assertStringNotContainsString('addStyleSheet', $method[0]);
    }

    public function testTheBackendTellsAnErrorInTheScss(): void
    {
        $source = Files::read('src/admin/src/Controller/TemplateController.php');

        $this->assertMatchesRegularExpression('/\$ktemplate->createCacheDir\(\);\s+if \(\$ktemplate->getScssError\(\) !== \'\'\) \{[^}]*\$this->app->enqueueMessage\(/', $source);
    }
}
