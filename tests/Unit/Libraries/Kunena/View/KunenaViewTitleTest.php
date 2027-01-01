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

namespace Kunena\Tests\Unit\Libraries\Kunena\View;

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\View\KunenaView;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The title of a page of a view: a "<" in it is text, and with the name of the site after the title (the option of Joomla) and a board
 * which has the name of the site, the text of Joomla for the two got one value: an error of PHP.
 */
final class KunenaViewTitleTest extends UnitTestCase
{
    private ?Language $saved = null;

    protected function setUp(): void
    {
        $this->requireJoomla();

        $language = $this->createStub(Language::class);
        $language->method('_')->willReturnCallback(static fn ($key) => $key === 'JPAGETITLE' ? '%1$s - %2$s' : $key);

        $this->saved       = Factory::$language;
        Factory::$language = $language;
    }

    protected function tearDown(): void
    {
        Factory::$language = $this->saved;
    }

    private function title(string $title, int $siteName): string
    {
        $app = $this->createStub(CMSApplication::class);
        $app->method('get')->willReturnCallback(static fn ($name, $default = null) => ['sitename' => 'My site', 'sitename_pagetitles' => $siteName][$name] ?? $default);

        $document = new HtmlDocument();
        $view     = $this->bare(KunenaView::class, [
            'app'      => $app,
            'config'   => (object) ['boardTitle' => 'My site'],
            'state'    => new Registry(),
            'document' => $document,
        ]);
        $view->setTitle($title);

        return $document->getTitle();
    }

    public function testTheNameOfTheSiteIsAddedOnceWhenTheBoardHasIt(): void
    {
        $this->assertSame('Access denied - My site', $this->title('Access denied', 2));
    }

    public function testATitleWithALessThanSignIsWhole(): void
    {
        $this->assertSame('My site - I <3 this forum - My site', $this->title('I <3 this forum', 1));
    }
}
