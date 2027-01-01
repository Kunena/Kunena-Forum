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

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The unread topics of one category without the filter bar (the template option "ajaxTopicList" off): the list was that of the whole
 * forum, as the category was read only with the filters of the bar.
 */
final class ListDisplayCategoryTest extends UnitTestCase
{
    public function testTheCategoryIsReadWithoutTheFilterBar(): void
    {
        $code = Files::read('src/site/src/Controller/Topic/Listing/ListDisplay.php');

        $this->assertLessThan(strpos($code, "params->get('ajaxTopicList'"), strpos($code, 'filterByCategories(KunenaCategoryHelper::getCategories([$catid]'));
    }

    /**
     * A moderator who ignores a member did not see the topics of that member in the lists of his work: those which wait for approval, the
     * deleted ones and the topics without an answer. (The lists need a whole site: their code is read.)
     */
    public function testTheWorkOfAModeratorHasTheTopicsOfWhomHeIgnores(): void
    {
        $folder = 'src/site/src/Controller/Topic/Listing/';

        $this->assertMatchesRegularExpression('/if \(!\$work\) \{\s+\$finder->filterOutAuthors\(/', Files::read($folder . 'ListDisplay.php'));
        $this->assertStringContainsString("applyFilters(\$finder, false, \in_array(\$this->state->get('list.mode'), ['unapproved', 'deleted'], true));", Files::read($folder . 'Recent/TopicListingRecentDisplay.php'));
        $this->assertStringContainsString('applyFilters($finder, false, true);', Files::read($folder . 'Moderator/TopicListingModeratorDisplay.php'));
        $this->assertStringContainsString('applyFilters($finder);', Files::read($folder . 'User/TopicListingUserDisplay.php'));
    }
}
