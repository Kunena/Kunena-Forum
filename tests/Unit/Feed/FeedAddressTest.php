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

namespace Kunena\Tests\Unit\Feed;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The addresses of the feeds: only the layout "feed" has a controller for a feed, so view=category&format=feed (without
 * layout=feed), layout=default and layout=posts ended in "View not found", and some links of the forum were built that way.
 */
class FeedAddressTest extends TestCase
{
    private const SRC = __DIR__ . '/../../../src/';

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
}
