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

namespace Kunena\Tests\Unit\Component\Site\Controller\Topic\Listing;

use Kunena\Forum\Site\Controller\Topic\Listing\Recent\TopicListingRecentDisplay;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\TestWith;
use ReflectionMethod;

/**
 * Two menu items "Recent topics", each with its own categories: the canonical address of the second was the one of the first, so the search
 * engines left the second out. (The page itself needs a whole site: its code is read.)
 */
final class TopicListingRecentCanonicalTest extends UnitTestCase
{
    #[TestWith([['view' => 'topics', 'mode' => 'replies'], 'replies', true])]
    #[TestWith([['view' => 'topics'], 'default', true])]
    #[TestWith([['view' => 'topics', 'layout' => 'default', 'mode' => 'sticky'], 'sticky', true])]
    #[TestWith([['view' => 'topics', 'mode' => 'sticky'], 'replies', false])]
    #[TestWith([['view' => 'topics', 'layout' => 'posts', 'mode' => 'recent'], 'recent', false])]
    #[TestWith([['view' => 'home'], 'replies', false])]
    public function testTheListOfTheMenuItemIsItsOwnOriginal(array $query, string $mode, bool $expected): void
    {
        $this->requireJoomla();
        $this->assertStringContainsString('&Itemid=\' . (int) $activeItem->id)', Files::read('src/site/src/Controller/Topic/Listing/Recent/TopicListingRecentDisplay.php'));
        $this->assertSame($expected, (new ReflectionMethod(TopicListingRecentDisplay::class, 'isListOfMenuItem'))->invoke(null, $query, $mode));
    }

    /**
     * With search engine friendly addresses the request has no route of its own: the pages had no canonical address at all, and a list which
     * has one of its own gave it only to replace another.
     */
    public function testAPageWithoutARouteIsItsOwnOriginal(): void
    {
        $this->assertStringContainsString('KunenaSocialMeta::canonicalUrl(KunenaRoute::_()) ?: htmlspecialchars(KunenaSocialMeta::pageUrl())', Files::read('src/libraries/kunena/src/Controller/Application/Display.php'));
        $this->assertStringContainsString('$this->setCanonicalLink($doc, $canonicalUrl);', Files::read('src/site/src/Controller/Topic/Listing/Recent/TopicListingRecentDisplay.php'));

        foreach (['Topic/Listing/Recent/TopicListingRecentDisplay', 'Topic/Listing/User/TopicListingUserDisplay', 'Message/Listing/Recent/MessageListingRecentDisplay'] as $file) {
            $this->assertStringNotContainsString('_links[', Files::read("src/site/src/Controller/$file.php"), $file);
        }
    }

    /**
     * The index of the forum at an address without a menu item of the forum (component/kunena) named the home page of the site as its original.
     */
    public function testTheIndexDoesNotNameTheHomePageOfTheSiteAsItsOriginal(): void
    {
        $this->assertMatchesRegularExpression("/getActive\\(\\)\\?->component === 'com_kunena'\\s+\\? .*\\s+: 'index\\.php\\?option=com_kunena&view=category&layout=list';/", Files::read('src/site/src/Controller/Category/Index/CategoryIndexDisplay.php'));
    }

    /**
     * A list of posts: not found for a user who does not exist, out of the index when it is empty, and each page has its own title.
     */
    public function testTheListsOfPosts(): void
    {
        $source = Files::read('src/site/src/Controller/Message/Listing/Recent/MessageListingRecentDisplay.php');

        $this->assertStringContainsString('if ($user instanceof KunenaUser && !$user->exists() && !$user->registerDate && !$this->pagination->total && !$this->embedded) {', $source);
        $this->assertMatchesRegularExpression('/if \(!\$this->messages\) \{\s+\$this->keepOutOfIndex\(\);/', $source);
        $this->assertStringContainsString('$this->setTitle($title . $pageText);', $source);
        $this->assertStringContainsString('$this->setTitle($params_title . $pageText);', $source);
    }
}
