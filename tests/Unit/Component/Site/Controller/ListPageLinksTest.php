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

namespace Kunena\Tests\Unit\Component\Site\Controller;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The links behind a list keep what the list shows (the lists need a whole site: their code is read; list-filters-pages.cy.js opens the
 * lists which a guest sees).
 */
final class ListPageLinksTest extends UnitTestCase
{
    /**
     * "More" under the topics of a profile (all of them) opened the list with the default time, the last month.
     */
    public function testMoreOfAProfileHasTheTimeOfTheList(): void
    {
        $source = Files::read('src/site/src/Controller/Topic/Listing/User/TopicListingUserDisplay.php');

        $this->assertSame(1, preg_match('/\$this->moreUri = new Uri\((.*?)\n\s*\);/s', $source, $address));
        $this->assertStringContainsString("'&sel=' . \$this->state->get('list.time')", $address[1]);
    }

    /**
     * Page 2 of a search in one topic searched the whole forum, and page 2 of the posts in German had the posts of the page's own language.
     */
    public function testTheNextPageHasTheTopicAndTheLanguage(): void
    {
        $this->assertStringContainsString("->setAdditionalUrlParam('topic_id', ", Files::read('src/site/src/Controller/Search/Results/SearchResultsDisplay.php'));
        $this->assertStringContainsString("->setAdditionalUrlParam('flang', \$language)", Files::read('src/site/src/Controller/Message/Listing/Recent/MessageListingRecentDisplay.php'));
    }

    /**
     * The list of a member without a mode had his favorites first for everybody, who may not see them ("favorites" gives 403).
     */
    public function testTheOrderDoesNotTellTheFavorites(): void
    {
        $this->assertMatchesRegularExpression(
            "/if \(!\\\$private\) \{\s*\\\$finder->order\('favorite', -1, 'ut'\);/",
            Files::read('src/site/src/Controller/Topic/Listing/User/TopicListingUserDisplay.php'),
        );
    }

    /**
     * The name in the filter of the moderation log (ci-admin, j.doe) was not in the links to the other pages.
     */
    public function testTheLogKeepsTheNameOfItsFilter(): void
    {
        $this->assertStringContainsString(
            "->setAdditionalUrlParam('fuser', \$this->logFilters['user'])",
            Files::read('src/site/src/Controller/Topic/Modlog/TopicModlogDisplay.php'),
        );
    }
}
