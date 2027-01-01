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
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\User\KunenaUserIgnore;
use Kunena\Forum\Site\Controllers\TopicController;
use Kunena\Forum\Site\Model\TopicsModel;
use Kunena\Tests\Integration\Component\ControllerTestCase;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * The lists of the module "Kunena Latest", which gives its settings to the model of the topics.
 */
final class TopicsModelLatestModuleTest extends ControllerTestCase
{
    protected function controller(): string
    {
        return TopicController::class;
    }

    protected function setUp(): void
    {
        parent::setUp();

        // The lists of the ignored users are kept for the request.
        $this->replace(KunenaUserIgnore::class, 'lists', []);
    }

    /**
     * The model as the module makes it, for member 10. Topic 1 is of member 11, topic 2 of member 12.
     */
    private function model(array $params, array $profile = []): TopicsModel
    {
        $this->user(10, $profile + ['userListtime' => -2]);
        $this->user(11);
        $this->user(12);
        $now = time();

        foreach ([1 => 11, 2 => 12] as $id => $author) {
            $this->insertRow('#__kunena_topics', [
                'id'                => $id, 'category_id' => self::CATEGORY, 'subject' => "Topic $id", 'posts' => 1, 'first_post_id' => $id, 'first_post_time' => $now - 60,
                'first_post_userid' => $author, 'last_post_id' => $id, 'last_post_time' => $now - 60, 'last_post_userid' => $author, 'language' => '*',
            ]);
            $this->insertRow('#__kunena_messages', ['id' => $id, 'thread' => $id, 'catid' => self::CATEGORY, 'userid' => $author, 'name' => "Name $author", 'subject' => "Topic $id", 'time' => $now - 60, 'ip' => '']);
            $this->insertRow('#__kunena_messages_text', ['mesid' => $id, 'message' => "Message $id"]);
        }

        $document = $this->createStub(Document::class);
        $document->method('getType')->willReturn('html');
        // A refused task: the application of a request.
        $this->runTask('post', 10, [], 'wrong', 'site');
        $app = Factory::getApplication();
        $app->method('getDocument')->willReturn($document);
        $app->method('getMenu')->willReturn($this->createStub(AbstractMenu::class));
        $app->method('getUserStateFromRequest')->willReturnCallback(static fn ($key, $request, $default = null) => $default);

        $model = new TopicsModel(['ignore_request' => false]);
        $model->initialize($params + [
            'limitstart' => 0, 'limit' => 5, 'userid' => 0, 'topics_categories_klatest' => ['0'], 'topics_catselection_klatest' => 1, 'topics_time' => 168, 'modlastestcontext' => true,
        ]);

        return $model;
    }

    /**
     * The ids of the authors of the list.
     */
    private function authors(TopicsModel $model): array
    {
        $rows = $model->getState('layout') === 'posts' ? $model->getMessages() : $model->getTopics();
        $ids  = array_map(static fn ($row): int => (int) ($row->first_post_userid ?? $row->userid), $rows);
        sort($ids);

        return $ids;
    }

    /**
     * The module showed the topics and the posts of the users whom the member ignores.
     */
    #[TestWith(['posts', 'recent'])]
    #[TestWith(['default', 'topics'])]
    #[TestWith(['default', 'noreplies'])]
    public function testTheUsersWhomTheMemberIgnoresAreLeftOut(string $layout, string $mode): void
    {
        $this->insertRow('#__kunena_user_ignore', ['user_id' => 10, 'ignored_id' => 12, 'created_time' => 1]);

        $this->assertSame([11], $this->authors($this->model(['layout' => $layout, 'mode' => $mode])));
    }

    #[TestWith(['posts', 'recent'])]
    #[TestWith(['default', 'topics'])]
    public function testWithoutIgnoredUsersEverybodyIsInTheList(string $layout, string $mode): void
    {
        $this->assertSame([11, 12], $this->authors($this->model(['layout' => $layout, 'mode' => $mode])));
    }

    /**
     * A member with a period of his own in his profile ("for pages") got that one in the module too.
     */
    #[TestWith([-2])]
    #[TestWith([24])]
    public function testThePeriodIsTheOneOfTheModule(int $own): void
    {
        $this->assertSame(8760, $this->model(['layout' => 'default', 'mode' => 'topics', 'topics_time' => 8760], ['userListtime' => $own])->getState('list.time'));
    }

    /**
     * "Show categories" without a category: the topics of all of them, but no post.
     */
    #[TestWith(['posts', 'recent', 0])]
    #[TestWith(['posts', 'recent', []])]
    #[TestWith(['default', 'topics', []])]
    public function testNoCategoryChosenIsAllOfThem(string $layout, string $mode, mixed $none): void
    {
        $this->assertSame([11, 12], $this->authors($this->model(['layout' => $layout, 'mode' => $mode, 'topics_categories_klatest' => $none])));
    }

    /**
     * "Hide categories" with only a deleted one: it hides nothing. It hid all of them.
     */
    public function testADeletedCategoryHidesNothing(): void
    {
        $this->setting(['latestCategory' => [99], 'latestCategoryIn' => 0]);

        $this->assertSame([11, 12], $this->authors($this->model(['layout' => 'default', 'mode' => 'topics', 'topics_catselection_klatest' => -1])));
    }

    /**
     * A menu item with "Show" and the list of the categories on "Use Global", or without a chosen one, was an empty page.
     */
    #[TestWith([[''], [self::CATEGORY], true])]
    #[TestWith([[''], [self::OTHER_CATEGORY], false])]
    #[TestWith([[], [self::OTHER_CATEGORY], true])]
    #[TestWith([[self::OTHER_CATEGORY], [self::CATEGORY], false])]
    public function testAMenuItemWithTheGlobalCategories(array $chosen, array $global, bool $listed): void
    {
        $this->setting(['latestCategory' => $global, 'latestCategoryIn' => 1]);

        $model = $this->model(['layout' => 'default', 'mode' => 'topics', 'modlastestcontext' => false, 'topics_catselection' => 1, 'topics_categories' => $chosen]);

        // The categories as the pages (TopicListingRecentDisplay, MessageListingRecentDisplay) take them from the model.
        $categories = KunenaCategoryHelper::getCategories($model->getState('list.categories'), !$model->getState('list.categories.in'));

        $this->assertSame($listed, isset($categories[self::CATEGORY]));
    }

    /**
     * The only category of the global setting was deleted: nobody saw a topic any more. A category which is there still limits the list.
     */
    #[TestWith([[99], [11, 12]])]
    #[TestWith([[99, self::CATEGORY], [11, 12]])]
    #[TestWith([[99, self::OTHER_CATEGORY], []])]
    public function testADeletedCategoryOfTheSettingsIsNoCategory(array $chosen, array $expected): void
    {
        $this->setting(['latestCategory' => $chosen, 'latestCategoryIn' => 1]);

        $this->assertSame($expected, $this->authors($this->model(['layout' => 'default', 'mode' => 'topics', 'topics_catselection_klatest' => -1])));
    }
}
