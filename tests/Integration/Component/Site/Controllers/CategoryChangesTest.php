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

namespace Kunena\Tests\Integration\Component\Site\Controllers;

use Closure;
use Joomla\Registry\Registry;
use Kunena\Forum\Administrator\Controller\CategoriesController;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;
use Kunena\Forum\Libraries\Template\KunenaTemplate;
use Kunena\Forum\Libraries\Tools\KunenaCategoryMerge;
use Kunena\Tests\Integration\Component\ControllerTestCase;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * What the members see after a change of the categories.
 */
class CategoryChangesTest extends ControllerTestCase
{
    protected string $class = CategoryChangesCode::class;

    protected array $superUsers = [10];

    protected function controller(): string
    {
        return $this->class;
    }

    protected function setUp(): void
    {
        parent::setUp();
        \defined('JPATH_COMPONENT') || \define('JPATH_COMPONENT', JPATH_ROOT . '/components/com_kunena');
        \defined('KPATH_FRAMEWORK') || \define('KPATH_FRAMEWORK', \dirname(__DIR__, 5) . '/src/libraries/kunena');
        $template         = $this->createStub(KunenaTemplate::class);
        $template->params = new Registry(['disableEmoticons' => '1']);
        $this->replace(KunenaTemplate::class, '_instances', ['agora' => $template]);
        array_map($this->user(...), [10, 20, 21, 40]);
        $this->insertRow('#__kunena_user_categories', ['user_id' => 10, 'category_id' => 0, 'role' => 2, 'params' => '']);
        $this->getDBDriver()->setQuery("CREATE TABLE IF NOT EXISTS #__contentitem_tag_map (type_alias varchar(255) NOT NULL DEFAULT '', content_item_id int NOT NULL DEFAULT 0, tag_id int NOT NULL DEFAULT 0)")->execute();
        $this->insertRow('#__kunena_topics', ['id' => 1, 'category_id' => 2, 'subject' => 'Topic', 'hold' => 0, 'posts' => 1, 'first_post_id' => 1, 'last_post_id' => 1, 'first_post_time' => 1000, 'last_post_time' => 1000, 'first_post_userid' => 20, 'last_post_userid' => 20, 'language' => '*']);
        $this->insertRow('#__kunena_messages', ['id' => 1, 'thread' => 1, 'catid' => 2, 'userid' => 20, 'name' => 'x', 'subject' => 'Topic', 'time' => 1000, 'hold' => 0]);
        $this->insertRow('#__kunena_messages_text', ['mesid' => 1, 'message' => 'Text']);
    }

    protected function tearDown(): void
    {
        $this->getDBDriver()->setQuery('DROP TABLE IF EXISTS #__contentitem_tag_map')->execute();
        parent::tearDown();
    }

    private function as(int $user, Closure $code): mixed
    {
        $this->class      = CategoryChangesCode::class;
        CategoryChangesCode::$code = $code;
        $this->runTask('go', $user, [], 'post', 'site');

        return CategoryChangesCode::$result;
    }

    private function set(string $sql): void
    {
        $this->getDBDriver()->setQuery("UPDATE #__kunena_categories SET $sql")->execute();
    }

    private function strangerReads(): bool
    {
        return $this->as(21, fn () => KunenaTopicHelper::get(1)->isAuthorised('read'));
    }

    /**
     * The topic was private for its starter and the moderators, and a member with a reply which waits for approval could read it.
     */
    public function testAWaitingReplyDoesNotListTheTopicOfAnotherInAHelpdesk(): void
    {
        // The member 21 replied while the topic was in an open category with review; the reply waits, and the topic goes to a helpdesk.
        $this->insertRow('#__kunena_messages', ['id' => 2, 'parent' => 1, 'thread' => 1, 'catid' => 2, 'userid' => 21, 'name' => 'y', 'subject' => 'Topic', 'time' => 1100, 'hold' => 1]);
        $this->insertRow('#__kunena_messages_text', ['mesid' => 2, 'message' => 'Waiting']);
        $this->set("params = '{\"ownTopicsOnly\":\"1\"}' WHERE id = 3");
        $this->assertTrue($this->as(10, fn (): bool => (bool) KunenaTopicHelper::get(1)->move(KunenaCategoryHelper::get(3))));

        $this->assertFalse($this->strangerReads());
        $this->assertSame(0, $this->as(21, fn () => KunenaTopicHelper::getLatestTopics(false, 0, 20)[0]));
    }

    private function sees(int $user, int $category): array
    {
        return $this->as($user, function () use ($category): array {
            $c = KunenaCategoryHelper::get($category);

            return ['listed' => KunenaTopicHelper::getLatestTopics($category, 0, 20)[0], 'mayPost' => $c->isAuthorised('topic.create'), 'button' => $c->getNewTopicCategory()->exists()];
        });
    }

    public function testACategoryWhoseOnlyChannelIsDeletedShowsItsOwnTopicsAgain(): void
    {
        $this->set("channels = '3' WHERE id = 2");
        $this->class = CategoriesController::class;
        $this->runTask('delete', 10, ['cid' => [3]], 'post', 'administrator');
        $this->assertOnlyMessage('COM_KUNENA_A_CATEGORY_DELETED', 'success');

        $this->assertSame(['listed' => 1, 'mayPost' => true, 'button' => true], $this->sees(20, 2));
    }

    public function testACategoryWhichShowsAMergedOneShowsTheOtherOne(): void
    {
        // Category 4 shows category 2; 2 is merged into 3.
        $this->set("access = 1, channels = '2' WHERE id = 4");
        $this->assertSame(1, $this->sees(20, 4)['listed']);
        $this->as(10, fn (): array => KunenaCategoryMerge::mergeOnSite(2, 3, 'delete'));

        $this->assertSame(1, $this->sees(20, 4)['listed']);
    }

    /**
     * The first post of the topic waits again after an edit, and the answer of the moderator is the first one which is shown: a split or a move
     * made the post of the starter a reply, and the topic was closed for him.
     */
    #[TestWith([2, [3], false])]
    #[TestWith([3, false, true])]
    public function testTheStarterStillReadsHisTopicAfterASplitOrAMove(int $category, array|bool $ids, bool $shadow): void
    {
        $this->insertRow('#__kunena_messages', ['id' => 2, 'parent' => 1, 'thread' => 1, 'catid' => 2, 'userid' => 10, 'name' => 'y', 'subject' => 'Topic', 'time' => 1100, 'hold' => 0]);
        $this->insertRow('#__kunena_messages', ['id' => 3, 'parent' => 1, 'thread' => 1, 'catid' => 2, 'userid' => 10, 'name' => 'y', 'subject' => 'Topic', 'time' => 1200, 'hold' => 0]);
        $this->insertRow('#__kunena_messages_text', ['mesid' => 2, 'message' => 'Answer']);
        $this->insertRow('#__kunena_messages_text', ['mesid' => 3, 'message' => 'Other']);
        $this->getDBDriver()->setQuery('UPDATE #__kunena_messages SET hold = 1 WHERE id = 1')->execute();
        $this->getDBDriver()->setQuery('UPDATE #__kunena_topics SET posts = 2, first_post_id = 2, first_post_time = 1100, first_post_userid = 10, last_post_id = 3, last_post_time = 1200, last_post_userid = 10')->execute();
        $this->set("params = '{\"ownTopicsOnly\":\"1\"}' WHERE id IN (2, 3)");
        $reads = function (int $topic): bool {
            // The next request.
            $this->replace(KunenaTopicHelper::class, '_unapprovedOf', []);

            return $this->as(20, fn () => KunenaTopicHelper::get($topic)->isAuthorised('read'));
        };

        $this->assertTrue($reads(1));
        $this->assertTrue($this->as(10, fn (): bool => (bool) KunenaTopicHelper::get(1)->move(KunenaCategoryHelper::get($category), $ids, $shadow)));
        $this->assertTrue($reads((int) $this->fetchAll('SELECT thread FROM #__kunena_messages WHERE id = 1')[0]['thread']));
    }

    /**
     * A waiting topic of a member goes into the topic of another member: its post does not make him the starter there.
     */
    public function testTheAuthorOfAWaitingTopicDoesNotReadTheTopicItIsMergedInto(): void
    {
        $this->insertRow('#__kunena_topics', ['id' => 2, 'category_id' => 2, 'subject' => 'Topic', 'hold' => 1, 'posts' => 1, 'first_post_id' => 2, 'last_post_id' => 2, 'first_post_time' => 900, 'last_post_time' => 900, 'first_post_userid' => 21, 'last_post_userid' => 21, 'language' => '*']);
        $this->insertRow('#__kunena_messages', ['id' => 2, 'thread' => 2, 'catid' => 2, 'userid' => 21, 'name' => 'y', 'subject' => 'Topic', 'time' => 900, 'hold' => 1]);
        $this->insertRow('#__kunena_messages_text', ['mesid' => 2, 'message' => 'Waiting']);
        $this->set("params = '{\"ownTopicsOnly\":\"1\"}' WHERE id = 2");
        $this->assertTrue($this->as(10, fn (): bool => (bool) KunenaTopicHelper::get(2)->move(KunenaTopicHelper::get(1))));
        // The next request.
        $this->replace(KunenaTopicHelper::class, '_unapprovedOf', []);
        $this->assertFalse($this->strangerReads());
    }
}

/**
 * Runs a piece of code as a task: with the user, the rights and the session of a request.
 */
class CategoryChangesCode
{
    public static ?Closure $code = null;

    public static mixed $result = null;

    protected ?string $redirect = null;

    public function go(): void
    {
        self::$result = (self::$code)();
    }
}
