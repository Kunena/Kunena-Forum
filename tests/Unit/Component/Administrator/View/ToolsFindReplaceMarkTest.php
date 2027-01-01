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

namespace Kunena\Tests\Unit\Component\Administrator\View;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The preview of "Find and replace" marks the text which it finds in the text as it is: the escaped needle was looked for in the
 * escaped text, so a search of "amp" or "quot" was marked inside an entity ("&<mark>amp</mark>;" showed "&amp;"). The text is cut
 * at the needle first, and each part escaped.
 */
final class ToolsFindReplaceMarkTest extends UnitTestCase
{
    public function testTheTextIsCutBeforeItIsEscaped(): void
    {
        $layout = Files::read('src/admin/tmpl/tools/findreplace.php');

        $this->assertStringContainsString("preg_split('/(' . preg_quote(\$needle, '/') . ')/u'", $layout);
        $this->assertStringNotContainsString("preg_quote(\$this->escape(\$needle), '/')", $layout);
    }
}
