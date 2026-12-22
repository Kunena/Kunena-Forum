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

namespace Kunena\Tests\Unit\Libraries\Kunena\Controller;

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Document\HtmlDocument;
use Kunena\Forum\Libraries\Controller\KunenaControllerDisplay;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * A display controller of the tests, made without a request.
 */
class TitleDisplay extends KunenaControllerDisplay
{
    protected function display()
    {
        return null;
    }
}

/**
 * The title of a page is plain text, which Joomla escapes: a "<" in it (the subject "I <3 this forum") is a part of it. The title was
 * cut there, and the name of the board, which comes after it, was lost too.
 */
class KunenaControllerDisplayTitleTest extends UnitTestCase
{
    public function testATitleWithALessThanSignIsWhole(): void
    {
        $this->requireJoomla();

        $app = $this->createStub(CMSApplication::class);
        $app->method('get')->willReturnCallback(static fn ($name, $default = null) => $default);

        $document   = new HtmlDocument();
        $controller = $this->bare(TitleDisplay::class, ['document' => $document, 'app' => $app, 'config' => (object) ['boardTitle' => 'The board']]);

        $this->invoke($controller, 'setTitle', 'I <3 this forum');
        $this->assertSame('I <3 this forum - The board', $document->getTitle());

        $this->invoke($controller, 'setTitle', 'a <b && c', true);
        $this->assertSame('a <b && c', $document->getTitle());
    }
}
