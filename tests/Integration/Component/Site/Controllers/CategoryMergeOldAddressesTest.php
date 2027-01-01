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

namespace Kunena\Tests\Integration\Component\Site\Controllers;

use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;
use Kunena\Forum\Libraries\Tools\KunenaCategoryMerge;
use Kunena\Forum\Site\Controllers\TopicController;
use Kunena\Tests\Integration\Component\ControllerTestCase;

/**
 * The tool "Merge categories" with "Delete it": a topic which was moved out of the category earlier has its old address in a link there. The link was deleted
 * with the category, and the bookmarks and the search results of a topic which had nothing to do with the merge were not found.
 */
final class CategoryMergeOldAddressesTest extends ControllerTestCase
{
    protected array $superUsers = [10];

    protected function controller(): string
    {
        return TopicController::class;
    }

    protected function tearDown(): void
    {
        $this->getDBDriver()->setQuery('DROP TABLE IF EXISTS #__contentitem_tag_map')->execute();
        parent::tearDown();
    }

    public function testTheOldAddressOfATopicWhichWasMovedEarlierStillLeadsToIt(): void
    {
        $this->user(10);

        foreach ([70 => 'from', 71 => 'into', 72 => 'elsewhere'] as $id => $name) {
            $this->insertRow('#__kunena_categories', ['id' => $id, 'parentid' => self::CATEGORY, 'name' => $name, 'alias' => $name, 'published' => 1, 'accesstype' => 'joomla.level', 'access' => 1, 'params' => '{}']);
        }

        // The topic 2 is in "elsewhere" now, with the link 1 in "from".
        foreach ([1 => [70, 2], 2 => [72, 0]] as $id => [$catid, $moved]) {
            $this->insertRow('#__kunena_topics', ['id' => $id, 'category_id' => $catid, 'subject' => 'Topic', 'hold' => 0, 'moved_id' => $moved, 'first_post_time' => 1000, 'last_post_time' => 1000, 'language' => '*']);
        }

        // The table of the tags of Joomla is not in the schema of the tests.
        $this->getDBDriver()->setQuery("CREATE TABLE IF NOT EXISTS #__contentitem_tag_map (type_alias varchar(255) NOT NULL DEFAULT '', content_item_id int NOT NULL DEFAULT 0, tag_id int NOT NULL DEFAULT 0)")->execute();

        // The application and the user of a task.
        $this->runTask('post', 10, [], 'wrong', 'site');
        $result = KunenaCategoryMerge::mergeOnSite(70, 71, KunenaCategoryMerge::AFTER_DELETE);

        $this->assertTrue($result['closed']);
        $this->assertSame([], $this->fetchAll('SELECT id FROM #__kunena_categories WHERE id = 70'));
        $this->assertEquals([['id' => 1, 'category_id' => 71, 'hold' => 2], ['id' => 2, 'category_id' => 72, 'hold' => 0]], $this->fetchAll('SELECT id, category_id, hold FROM #__kunena_topics ORDER BY id'));
        $this->replace(KunenaTopicHelper::class, '_instances', []);
        $this->assertSame(2, (int) KunenaTopicHelper::get(1)->getTopic()->id);
    }
    /**
     * The subcategories of the merged category come after those of the other one, in the order they had.
     */
    public function testTheSubcategoriesComeAfterTheOthers(): void
    {
        $this->user(10);

        foreach ([[70, self::CATEGORY, 1], [71, self::CATEGORY, 2], [80, 71, 1], [81, 71, 2], [82, 70, 2], [83, 70, 1]] as [$id, $parent, $ordering]) {
            $this->insertRow('#__kunena_categories', [
                'id'         => $id, 'parentid' => $parent, 'name' => "Forum $id", 'alias' => "forum-$id", 'published' => 1, 'ordering' => $ordering,
                'accesstype' => 'joomla.level', 'access' => 1, 'params' => '{}', 'channels' => 'THIS',
            ]);
        }

        $this->getDBDriver()->setQuery("CREATE TABLE IF NOT EXISTS #__contentitem_tag_map (type_alias varchar(255) NOT NULL DEFAULT '', content_item_id int NOT NULL DEFAULT 0, tag_id int NOT NULL DEFAULT 0)")->execute();
        $this->runTask('post', 10, [], 'wrong', 'site');

        $this->assertTrue(KunenaCategoryMerge::mergeOnSite(70, 71, KunenaCategoryMerge::AFTER_DELETE)['closed']);
        $this->assertSame([80, 81, 83, 82], array_map(intval(...), array_column($this->fetchAll('SELECT id FROM #__kunena_categories WHERE parentid = 71 ORDER BY ordering, id'), 'id')));
    }
    /**
     * The subcategories of a deleted category come after the categories of its parent.
     */
    public function testTheSubcategoriesOfADeletedCategoryComeLast(): void
    {
        $this->user(10);

        foreach ([[70, self::SECTION, 5], [71, self::SECTION, 6], [82, 70, 2], [83, 70, 1]] as [$id, $parent, $ordering]) {
            $this->insertRow('#__kunena_categories', [
                'id'         => $id, 'parentid' => $parent, 'name' => "Forum $id", 'alias' => "forum-$id", 'published' => 1, 'ordering' => $ordering,
                'accesstype' => 'joomla.level', 'access' => 1, 'params' => '{}', 'channels' => 'THIS',
            ]);
        }

        $this->getDBDriver()->setQuery("CREATE TABLE IF NOT EXISTS #__contentitem_tag_map (type_alias varchar(255) NOT NULL DEFAULT '', content_item_id int NOT NULL DEFAULT 0, tag_id int NOT NULL DEFAULT 0)")->execute();
        $this->runTask('post', 10, [], 'wrong', 'site');

        $this->assertTrue(KunenaCategoryHelper::get(70)->delete());
        $order = array_map(intval(...), array_column($this->fetchAll('SELECT id FROM #__kunena_categories WHERE parentid = ' . self::SECTION . ' ORDER BY ordering, id'), 'id'));
        $this->assertSame([71, 83, 82], \array_slice($order, -3));
    }
}
