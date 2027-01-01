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

namespace Kunena\Tests\Unit\Component\Site\Template\Aurelia;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * A quote without a link to its message: its text can have a list, a table or another quote, which HTML does not allow in a paragraph.
 * The browser ended the paragraph before it, and the rest of the quote stood outside of the box.
 */
final class QuoteIsABoxTest extends UnitTestCase
{
    public function testAListStaysInTheBoxOfTheQuote(): void
    {
        $this->requireJoomla();

        $layout = new class () {
            public string $msglink  = '';
            public string $username = 'Ann wrote: ';
            public string $content  = 'intro <ul><li>one</li></ul> outro';

            public function render(string $file): string
            {
                ob_start();
                include $file;

                return (string) ob_get_clean();
            }
        };
        $html = $layout->render(Files::path('src/site/template/aurelia/layouts/bbcode/quote/default.php'));
        $box  = \Dom\HTMLDocument::createFromString($html, LIBXML_NOERROR)->querySelector('.kmsgtext-quote');

        $this->assertSame('Ann wrote: intro one outro', trim((string) $box?->textContent));
        $this->assertCount(1, $box->querySelectorAll('li'));
    }
}
