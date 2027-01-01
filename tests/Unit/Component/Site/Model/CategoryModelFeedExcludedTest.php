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

namespace Kunena\Tests\Unit\Component\Site\Model;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The feed of a category leaves out the categories which the RSS settings exclude from "all the feeds" (rssExcludedCategories), as
 * the feeds of the topics do: the feed of an excluded category had its topics, and the feed of its parent those of the excluded
 * subcategories. None left is no topic (an empty list of categories is all of them). (The feed needs the database of a site: its
 * code is read.)
 */
final class CategoryModelFeedExcludedTest extends UnitTestCase
{
    /**
     * The start of an earlier request was kept in the session: the same feed without a start left out the newest topics.
     */
    public function testTheStartIsTheOneOfTheAddress(): void
    {
        $source = Files::read('src/site/src/Model/CategoryModel.php');

        $this->assertStringContainsString("\$value = max(0, \$this->getInt('limitstart', 0));", $source);
        $this->assertStringNotContainsString('_list_start"', $source);
    }

    public function testTheExcludedCategoriesAreNotInTheFeed(): void
    {
        $source = str_replace("\r\n", "\n", Files::read('src/site/src/Model/CategoryModel.php'));

        $this->assertSame(1, preg_match("/if \(\\\$format == 'feed'\) \{.*?KunenaTopicHelper::getLatestTopics/s", $source, $feed));
        $this->assertStringContainsString('$this->config->rssExcludedCategories', $feed[0]);
        $this->assertStringContainsString('$catid    = array_values(array_diff(array_map(intval(...), $catid), $excluded));', $feed[0]);
        $this->assertMatchesRegularExpression("/if \(\\\$catid === \[\]\) \{\n\s*\\\$this->total  = 0;\n\s*\\\$this->topics = \[\];/", $feed[0]);
    }
}
