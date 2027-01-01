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

namespace Kunena\Tests\Integration\Component\Site\Controller\Application\Topics\Feed;

use Joomla\CMS\Date\Date;
use Joomla\CMS\Document\Feed\FeedItem;
use Joomla\CMS\Document\FeedDocument;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Site\Controller\Application\Category\Feed\CategoryDisplay;
use Kunena\Forum\Site\Controller\Application\Topics\Feed\TopicsDisplay;
use Kunena\Tests\Integration\LibraryTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\Stub;
use ReflectionClass;

/**
 * A feed is read by everybody: the text of [hide], [confidential] and [private] and the address of the author are not in it.
 */
final class TopicsDisplayHiddenTextTest extends LibraryTestCase
{
    protected array $settings = [
        'rssWordCount'    => 0, 'rssAllowHtml' => 0, 'rssAuthorInTitle' => 0, 'rssAuthorFormat' => 'both', 'showEmail' => 0,
        'showImgForGuest' => 1, 'showFileForGuest' => 1,
    ];

    private function item(string $text, string $title = 'Title', string $feed = TopicsDisplay::class): FeedItem
    {
        $items    = [];
        $document = $this->createStub(FeedDocument::class);
        $document->method('addItem')->willReturnCallback(static function (FeedItem $item) use (&$items, $document): Stub {
            $items[] = $item;

            return $document;
        });

        $class   = new ReflectionClass($feed);
        $display = $class->newInstanceWithoutConstructor();
        $class->getProperty('config')->setValue($display, KunenaConfig::getInstance());
        $class->getProperty('document')->setValue($display, $document);
        $display->createItem($title, '/topic', $text, 'Category', new Date('2026-01-01'), 20, 'user20');

        $this->assertCount(1, $items);

        return $items[0];
    }

    public static function texts(): array
    {
        return [
            'hide'             => ['[hide]SECRET[/hide]'],
            'upper case'       => ['[HIDE]SECRET[/Hide]'],
            'hidetext'         => ['[hidetext]SECRET[/hidetext]'],
            'confidential'     => ['[confidential]SECRET[/confidential]'],
            'private'          => ['[private=20]SECRET[/private]'],
            'lines'            => ["[confidential]\nSECRET\n\nSECRET\n[/confidential]"],
            'nested'           => ['[hide]a[hide]SECRET[/hide]SECRET[/hide]'],
            'in another tag'   => ['[b][hide]SECRET[/hide][/b]'],
            'in a quote'       => ['[quote="Jane" post=1][confidential]SECRET[/confidential][/quote]'],
            'crossed'          => ['[hide][confidential]SECRET[/hide]SECRET[/confidential]'],
            'never closed'     => ['[hide]SECRET'],
            'closed in a code' => ['[hide]a [code][/hide][/code] SECRET[/hide]'],
        ];
    }

    #[DataProvider('texts')]
    public function testTheHiddenTextIsNotInTheFeed(string $text): void
    {
        $this->user(20);

        $description = $this->item("Before $text")->description;

        $this->assertStringContainsString('Before', $description);
        $this->assertStringNotContainsString('SECRET', $description);
    }

    public function testAGuestGetsNoAddressOfAnAuthorWhoHidesIt(): void
    {
        $this->user(20, ['hideEmail' => 1]);

        $item = $this->item('Text');

        $this->assertSame('user20', $item->author);
        $this->assertSame('', (string) ($item->authorEmail ?? ''));
    }

    /**
     * XML has no control characters, and Joomla lets them through: one of a PDF in a subject broke the whole feed.
     */
    public function testAControlCharacterIsNotInTheFeed(): void
    {
        $this->user(20);

        foreach ([TopicsDisplay::class, CategoryDisplay::class] as $feed) {
            $item  = $this->item("Te\x0Bxt", "Pri\x02ce", $feed);
            $title = htmlspecialchars(strip_tags($item->title), ENT_COMPAT, 'UTF-8');

            $this->assertSame('Price', $title, $feed);
            $this->assertSame('Text', $item->description, $feed);
        }
    }

    /**
     * Joomla takes tags out of a title: "Price <5 euro - by: Tom" was "Price".
     */
    public function testATitleKeepsItsText(): void
    {
        $this->user(20);

        foreach ([TopicsDisplay::class, CategoryDisplay::class] as $feed) {
            $item  = $this->item("Te\x0Bxt", 'Price <5 euro, a <div> and <3', $feed);
            $title = htmlspecialchars(strip_tags($item->title), ENT_COMPAT, 'UTF-8');

            $this->assertSame('Price &lt; 5 euro, a &lt; div&gt; and &lt; 3', $title, $feed);
            $this->assertSame('Text', $item->description, $feed);
        }
    }

    /**
     * The renderer of RSS writes the address of the feed as it is: without the friendly URLs it has a "&", which is no XML.
     */
    public function testTheAddressOfTheFeedIsEscaped(): void
    {
        $folder = \dirname(__DIR__, 8) . '/src/site/src/Controller/Application/';

        foreach (['Topics/Feed/TopicsDisplay.php', 'Category/Feed/CategoryDisplay.php'] as $file) {
            $code = (string) file_get_contents($folder . $file);

            $this->assertSame(1, preg_match('/\$this->document->link = (.*);/', $code, $link), $file);
            $this->assertStringNotContainsString('false', $link[1], $file);
            $this->assertStringContainsString("'port']) . \$this->document->link;", $code, $file);
        }
    }
}
