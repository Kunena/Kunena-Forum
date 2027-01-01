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

namespace Kunena\Tests\Integration\Component\Administrator\Model;

use Joomla\CMS\MVC\Model\State;
use Kunena\Forum\Administrator\Controller\TrashsController;
use Kunena\Forum\Administrator\Model\TrashsModel;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Forum\KunenaForum;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;
use Kunena\Forum\Libraries\Tools\KunenaCategoryMerge;
use Kunena\Tests\Integration\Component\ControllerTestCase;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;

/**
 * The links of moved topics in the trash of the backend, and the number of topics which the dashboard shows for it.
 */
final class TrashsModelLinkTest extends ControllerTestCase
{
    private const int MANAGER = 10;

    protected array $superUsers = [self::MANAGER];

    protected array $rights = ['core.manage:com_kunena'];

    protected function controller(): string
    {
        return TrashsController::class;
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->user(self::MANAGER);
        $this->insertRow('#__kunena_topics', ['id' => 1, 'category_id' => self::CATEGORY, 'subject' => 'Topic', 'hold' => 0, 'posts' => 1, 'first_post_id' => 1, 'last_post_id' => 1, 'first_post_time' => 1000, 'last_post_time' => 1000]);
        $this->insertRow('#__kunena_messages', ['id' => 1, 'parent' => 0, 'thread' => 1, 'catid' => self::CATEGORY, 'name' => 'Ann', 'subject' => 'Topic', 'time' => 1000, 'hold' => 0]);
        $this->insertRow('#__kunena_messages_text', ['mesid' => 1, 'message' => 'Text']);
        // A task without a choice: only the application and the user of a request of the backend.
        $this->runTask('restore', self::MANAGER, ['layout' => 'topics'], 'post', 'administrator');
    }

    private function trash(): array
    {
        $model = (new ReflectionClass(TrashsModel::class))->newInstanceWithoutConstructor();
        $model->setDatabase($this->getDBDriver());
        (new ReflectionProperty($model, 'state'))->setValue($model, new State(['filter.search' => '']));
        (new ReflectionProperty($model, '__state_set'))->setValue($model, true);
        $query = (new ReflectionMethod($model, 'getListQuery'))->invoke($model);

        return array_map(intval(...), array_column($this->getDBDriver()->setQuery($query)->loadAssocList(), 'id'));
    }

    private function dashboard(): int
    {
        return TrashsModel::countTopics($this->getDBDriver());
    }

    private function link(): int
    {
        return (int) ($this->fetchAll('SELECT id FROM #__kunena_topics WHERE moved_id > 0 ORDER BY id')[0]['id'] ?? 0);
    }

    private function live(): int
    {
        return (int) $this->fetchAll('SELECT id FROM #__kunena_topics WHERE moved_id = 0 ORDER BY id DESC')[0]['id'];
    }

    private function moveWithLink(int $category, bool $shadow): void
    {
        $this->assertNotFalse(KunenaTopicHelper::get($this->live(), true)->move(KunenaCategoryHelper::get($category), false, $shadow));
    }

    public function testALinkWhichIsDeletedOnItsOwnIsInTheTrash(): void
    {
        $this->moveWithLink(self::OTHER_CATEGORY, true);
        $link = $this->link();
        $this->assertGreaterThan(0, $link);

        // As the delete of a topic on the site (TopicsController, TopicModerationTrait).
        $this->assertTrue(KunenaTopicHelper::get($link, true)->publish(KunenaForum::TOPIC_DELETED));
        $this->assertSame([$link], $this->trash());
    }

    public function testTheDashboardCountsWhatTheTrashShowsAfterAMoveBack(): void
    {
        $this->moveWithLink(self::OTHER_CATEGORY, true);
        $this->moveWithLink(self::CATEGORY, false);
        $this->assertSame([], $this->trash());
        $this->assertSame(0, $this->dashboard());
    }

    public function testTheDashboardCountsWhatTheTrashShowsForATopicWithALink(): void
    {
        $this->moveWithLink(self::OTHER_CATEGORY, true);
        $this->assertTrue(KunenaTopicHelper::get($this->live(), true)->publish(KunenaForum::TOPIC_DELETED));
        $this->assertSame([$this->live()], $this->trash());
        $this->assertSame(1, $this->dashboard());
    }
    /**
     * The link which the move back hid is not deleted by anybody: it was in the trash when the topic was moved once more.
     */
    public function testALinkWhichAMoveBackHidIsNotInTheTrashAfterAnotherMove(): void
    {
        $this->moveWithLink(self::OTHER_CATEGORY, true);
        $this->moveWithLink(self::CATEGORY, false);
        $this->moveWithLink(self::OTHER_CATEGORY, false);
        $this->assertSame([[], 0], [$this->trash(), $this->dashboard()]);
    }
    /**
     * Nobody deleted the topic: its posts are in the other one.
     */
    public function testATopicWhichWasMergedIntoAnotherIsNotInTheTrash(): void
    {
        $this->insertRow('#__kunena_topics', ['id' => 2, 'category_id' => self::OTHER_CATEGORY, 'subject' => 'Other', 'hold' => 0, 'posts' => 1, 'first_post_id' => 2, 'last_post_id' => 2, 'first_post_time' => 900, 'last_post_time' => 900]);
        $this->insertRow('#__kunena_messages', ['id' => 2, 'parent' => 0, 'thread' => 2, 'catid' => self::OTHER_CATEGORY, 'name' => 'Ann', 'subject' => 'Other', 'time' => 900, 'hold' => 0]);
        $this->insertRow('#__kunena_messages_text', ['mesid' => 2, 'message' => 'Text']);

        $this->assertNotFalse(KunenaTopicHelper::get(1, true)->move(KunenaTopicHelper::get(2, true)));
        $this->assertSame([[], 0], [$this->trash(), $this->dashboard()]);
    }

    public function testTheLinksOfAMergedCategoryAreNotInTheTrash(): void
    {
        $this->moveWithLink(self::CLOSED_CATEGORY, true);
        KunenaCategoryMerge::mergeOnSite(self::CATEGORY, self::OTHER_CATEGORY, 'delete');
        $this->assertSame([[], 0], [$this->trash(), $this->dashboard()]);
    }

    public function testARestoredLinkWhichAMoveBackHidIsNotInTheTrash(): void
    {
        $this->moveWithLink(self::OTHER_CATEGORY, true);
        $link = KunenaTopicHelper::get($this->link(), true);
        $this->assertTrue($link->publish(KunenaForum::TOPIC_DELETED));
        $this->assertTrue($link->publish(KunenaForum::PUBLISHED));
        $this->moveWithLink(self::CATEGORY, false);
        $this->moveWithLink(self::OTHER_CATEGORY, false);
        $this->assertSame([[], 0], [$this->trash(), $this->dashboard()]);
    }
}
