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

namespace Kunena\Tests\Unit\Feed;

use Kunena\Forum\Libraries\Html\KunenaParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The addresses of the feeds: only the layout "feed" has a controller for a feed, so view=category&format=feed (without
 * layout=feed), layout=default and layout=posts ended in "View not found", and some links of the forum were built that way.
 */
final class FeedAddressTest extends TestCase
{
    private const string SRC = __DIR__ . '/../../../src/';

    private function source(string $file): string
    {
        return (string) file_get_contents(self::SRC . $file);
    }

    public function testAFeedWithoutItsLayoutIsMadeByTheFeedOfTheView(): void
    {
        $code = $this->source('site/src/Dispatcher/Dispatcher.php');

        $order = "/\\\$subview = \\\$input->getWord\('layout', 'default'\);.*?getType\(\) === 'feed' && \\\$subview !== 'feed'.*?\\\$subview = 'feed';.*?KunenaControllerApplication::getInstance\(\\\$view, \\\$subview/s";

        $this->assertMatchesRegularExpression($order, $code, 'The layout is changed before the controller is looked for.');
        $this->assertStringContainsString("'\\Feed\\\\' . ucfirst(\$view) . ucfirst(\$task)", $code, 'Only a view which has a feed.');
        $this->assertStringContainsString("\$input->set('mode', 'posts');", $code, 'layout=posts was the feed of the posts.');
    }

    public function testTheFeedOfACategoryHasAViewThatExists(): void
    {
        $code = $this->source('libraries/kunena/src/Forum/Category/KunenaCategory.php');

        $this->assertStringNotContainsString('view=rss', $code);
        $this->assertStringContainsString('view=category&format=feed', $code);
    }

    public static function linkFiles(): array
    {
        return [['site/src/Layout/Widget/WidgetFooter.php'], ['site/src/View/Common/HtmlView.php'], ['site/src/Layout/Category/CategoryIndex.php']];
    }

    #[DataProvider('linkFiles')]
    public function testNoFeedLinkLosesItsFormat(string $file): void
    {
        $code = $this->source($file);

        // "...&mode=topics?format=feed" inside the address: the format was part of the last value, the page was HTML.
        $this->assertDoesNotMatchRegularExpression('/KunenaRoute::_\("[^"]*\?format=feed/', $code);
        $this->assertStringNotContainsString('layout=default&{$rssType}") . \'?format=feed', $code);
    }

    public static function itemFeeds(): array
    {
        return [['site/src/Controller/Application/Topics/Feed/TopicsDisplay.php'], ['site/src/Controller/Application/Category/Feed/CategoryDisplay.php']];
    }

    /**
     * Joomla encodes each part of an address which has letters of another language ("Unicode Aliases"), with the "?" and the "#" in it: the link
     * lost its page and its post. (The feeds need a whole site: their code is read, and the line of the link is run.)
     */
    #[DataProvider('itemFeeds')]
    public function testTheLinkOfAnItemKeepsItsPageAndItsPost(string $file): void
    {
        $this->assertStringContainsString('$item->link        = KunenaParser::feedLink((string) $url);', $this->source($file));

        $link = KunenaParser::feedLink('/forum/кухня/12-тема?start=20#345');

        $this->assertSame('/forum/' . rawurlencode('кухня') . '/12-' . rawurlencode('тема') . '?start=20#345', $link);
        $this->assertSame('/forum/a%20b?x=1&y=2#3', KunenaParser::feedLink('/forum/a%20b?x=1&y=2#3'));
    }
}
