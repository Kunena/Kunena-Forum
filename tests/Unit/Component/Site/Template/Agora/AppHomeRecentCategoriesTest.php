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

namespace Kunena\Tests\Unit\Component\Site\Template\Agora;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The home page of the App layout of Agora counts and shows the topics of the categories of "Categories in recent topics", as the
 * list which its tile opens: it took every category which the visitor reads, so the tile counted topics (and the activity showed
 * them) which the list leaves out (5 new today, the list showed 3).
 */
final class AppHomeRecentCategoriesTest extends UnitTestCase
{
    public function testTheTileAndTheActivityHaveTheCategoriesOfTheRecentTopics(): void
    {
        $page = Files::read('src/site/template/agora/layoutsets/app/pages/category/list/default.php');

        $this->assertStringContainsString('$recentCategories = array_values(array_filter((array) $config->latestCategory, static fn (mixed $id): bool => $id && KunenaCategoryHelper::get((int) $id)->exists()))', $page);
        // None left: all of them. With "Hide" that is an empty list: false is every category, and all of them were left out.
        $this->assertStringContainsString('?: ($config->latestCategoryIn || empty($config->latestCategory[0]) ? false : []);', $page);
        $this->assertStringContainsString('$recentReverse    = !$config->latestCategoryIn;', $page);
        $this->assertSame(2, substr_count($page, 'KunenaTopicHelper::getLatestTopics($recentCategories, 0, '));
        $this->assertStringNotContainsString('KunenaTopicHelper::getLatestTopics(false, ', $page);
    }
}
