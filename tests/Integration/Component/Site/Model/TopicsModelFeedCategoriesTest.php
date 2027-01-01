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

namespace Kunena\Tests\Integration\Component\Site\Model;

use Joomla\CMS\Document\Document;
use Joomla\CMS\Factory;
use Joomla\CMS\Menu\AbstractMenu;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;
use Kunena\Forum\Site\Controllers\TopicController;
use Kunena\Forum\Site\Model\TopicsModel;
use Kunena\Tests\Integration\Component\ControllerTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The categories of the feeds: "Included categories" (only these) and "Excluded categories" (in no feed).
 */
final class TopicsModelFeedCategoriesTest extends ControllerTestCase
{
    protected function controller(): string
    {
        return TopicController::class;
    }

    public static function feeds(): array
    {
        return [
            'all'                             => [0, [0], [0], [self::CATEGORY, self::OTHER_CATEGORY]],
            'without the excluded one'        => [0, [0], [self::OTHER_CATEGORY], [self::CATEGORY]],
            'the included one'                => [0, [self::OTHER_CATEGORY], [0], [self::OTHER_CATEGORY]],
            'included, another one excluded'  => [0, [self::OTHER_CATEGORY], [self::CLOSED_CATEGORY], [self::OTHER_CATEGORY]],
            'included and excluded'           => [0, [self::OTHER_CATEGORY], [self::OTHER_CATEGORY], []],
            'the feed of a category'          => [self::CATEGORY, [0], [self::OTHER_CATEGORY], [self::CATEGORY]],
            'the feed of an excluded category' => [self::OTHER_CATEGORY, [0], [self::OTHER_CATEGORY], []],
        ];
    }

    #[DataProvider('feeds')]
    public function testTheCategoriesOfAFeed(int $catid, array $included, array $excluded, array $expected): void
    {
        $this->setting(['rssIncludedCategories' => $included, 'rssExcludedCategories' => $excluded, 'rssTimeLimit' => '1 year', 'rssLimit' => 20]);

        foreach ([self::CATEGORY, self::OTHER_CATEGORY] as $id) {
            $this->insertRow('#__kunena_topics', ['id' => $id, 'category_id' => $id, 'subject' => 'T', 'posts' => 1, 'hold' => 0, 'first_post_id' => $id, 'first_post_time' => time() - 60, 'last_post_id' => $id, 'last_post_time' => time() - 60, 'language' => '*']);
        }

        $document = $this->createStub(Document::class);
        $document->method('getType')->willReturn('feed');
        // A refused task: the application of a request.
        $this->runTask('post', 0, [], 'wrong', 'site');
        $app = Factory::getApplication();
        $app->method('getDocument')->willReturn($document);
        $app->method('getMenu')->willReturn($this->createStub(AbstractMenu::class));

        $model = new TopicsModel(['ignore_request' => false]);
        $model->initialize(['format' => 'feed', 'catid' => $catid]);
        $found = KunenaTopicHelper::getLatestTopics(
            $model->getState('list.categories'),
            0,
            20,
            ['reverse' => !$model->getState('list.categories.in'), 'exclude' => $model->getState('list.categories.exclude'), 'starttime' => 0],
        );

        $this->assertEqualsCanonicalizing($expected, array_map(intval(...), array_keys($found[1])));
    }

    /**
     * "RSS Limit" 0 is no limit: the feed had as many topics as a page of the list.
     */
    public function testAFeedWithoutALimitHasAllTopics(): void
    {
        $this->setting(['rssIncludedCategories' => [0], 'rssExcludedCategories' => [0], 'rssTimeLimit' => '1 year', 'rssLimit' => 0, 'threadsPerPage' => 1]);

        foreach ([1, 2, 3] as $id) {
            $this->insertRow('#__kunena_topics', ['id' => $id, 'category_id' => self::CATEGORY, 'subject' => 'T', 'posts' => 1, 'hold' => 0, 'first_post_id' => $id, 'first_post_time' => time() - 60, 'last_post_id' => $id, 'last_post_time' => time() - 60, 'language' => '*']);
        }

        $document = $this->createStub(Document::class);
        $document->method('getType')->willReturn('feed');
        $this->runTask('post', 0, [], 'wrong', 'site');
        $app = Factory::getApplication();
        $app->method('getDocument')->willReturn($document);
        $app->method('getMenu')->willReturn($this->createStub(AbstractMenu::class));

        $model = new TopicsModel(['ignore_request' => false]);
        $model->initialize(['format' => 'feed', 'catid' => self::CATEGORY]);

        $this->assertCount(3, $model->getTopics());

        // Not every topic of a large forum: as many as the option allows, else each request of the feed could use all the memory.
        $rows = [];

        for ($id = 4; $id <= 1100; $id++) {
            $rows[] = "($id, " . self::CATEGORY . ", 'T', 1, 0, $id, " . (time() - 60) . ", $id, " . (time() - 60) . ", '*', '')";
        }

        $this->getDBDriver()->setQuery('INSERT INTO #__kunena_topics (id, category_id, subject, posts, hold, first_post_id, first_post_time, last_post_id, last_post_time, language, params) VALUES ' . implode(',', $rows))->execute();
        $model = new TopicsModel(['ignore_request' => false]);
        $model->initialize(['format' => 'feed', 'catid' => self::CATEGORY]);

        $this->assertCount(999, $model->getTopics());
    }
}
