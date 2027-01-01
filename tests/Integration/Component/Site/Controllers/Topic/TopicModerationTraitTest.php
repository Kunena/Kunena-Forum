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

namespace Kunena\Tests\Integration\Component\Site\Controllers\Topic;

use Joomla\CMS\Factory;
use Joomla\Event\DispatcherInterface;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageHelper;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopic;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;
use Kunena\Forum\Libraries\Log\KunenaLog;
use Kunena\Forum\Libraries\Tables\TableKunenaMessages;
use Kunena\Forum\Libraries\Template\KunenaTemplate;
use Kunena\Forum\Site\Controllers\TopicController;
use Kunena\Tests\Integration\Component\ControllerTestCase;
use ReflectionProperty;

/**
 * The tasks of the moderators with a topic or a message (TopicModerationTrait), in the database: who may not do them changes
 * nothing, only the chosen topic or message is changed, and the moderation log has an entry for what was done only.
 */
final class TopicModerationTraitTest extends ControllerTestCase
{
    private const int ADMIN = 10;

    /**
     * Moderates CATEGORY and OTHER_CATEGORY.
     */
    private const int MODERATOR = 11;

    /**
     * Moderates OTHER_CATEGORY only.
     */
    private const int OTHER_MODERATOR = 12;

    /**
     * Moderates CATEGORY, and is banned.
     */
    private const int BANNED_MODERATOR = 13;

    private const int AUTHOR = 20;

    private const int MEMBER = 21;

    /**
     * The topic of the author, with three posts (FIRST, REPLY, LAST) and one which waits for approval. It has a poll.
     */
    private const int TOPIC = 1;

    private const int FIRST = 1;

    private const int REPLY = 2;

    private const int LAST = 3;

    private const int WAITING = 4;

    /**
     * A topic with two posts (5, 6) in the same category. It has a poll.
     */
    private const int OTHER_TOPIC = 2;

    /**
     * A topic with one post (7) in the category which only its moderators read.
     */
    private const int CLOSED_TOPIC = 3;

    protected array $settings = ['logModeration' => 1];

    protected function controller(): string
    {
        return TopicController::class;
    }

    protected function setUp(): void
    {
        parent::setUp();

        $template = $this->createStub(KunenaTemplate::class);
        $template->method('getUserTopicIcons')->willReturn([KunenaTopic::ICON_SOLVED => (object) ['id' => KunenaTopic::ICON_SOLVED]]);
        $this->replace(KunenaTemplate::class, '_instances', ['agora' => $template]);
        // The entries are written at the end of the request: the test reads them before.
        $this->replace(KunenaLog::class, 'entries', []);
        $this->replace(KunenaLog::class, 'flushRegistered', true);

        foreach ([self::ADMIN, self::MODERATOR, self::OTHER_MODERATOR, self::AUTHOR, self::MEMBER] as $id) {
            $this->user($id);
        }

        $this->user(self::BANNED_MODERATOR, ['banned' => '9999-12-31 23:59:59']);

        foreach ([[self::ADMIN, 0, 2], [self::MODERATOR, self::CATEGORY, 1], [self::MODERATOR, self::OTHER_CATEGORY, 1], [self::OTHER_MODERATOR, self::OTHER_CATEGORY, 1], [self::BANNED_MODERATOR, self::CATEGORY, 1]] as [$userid, $category, $role]) {
            $this->insertRow('#__kunena_user_categories', ['user_id' => $userid, 'category_id' => $category, 'role' => $role, 'params' => '']);
        }

        $this->getDBDriver()->setQuery('UPDATE #__kunena_categories SET numTopics = 2, numPosts = 5 WHERE id = ' . self::CATEGORY)->execute();
        $this->getDBDriver()->setQuery('UPDATE #__kunena_categories SET numTopics = 1, numPosts = 1 WHERE id = ' . self::CLOSED_CATEGORY)->execute();

        $this->topic(self::TOPIC, self::CATEGORY, [self::FIRST => self::AUTHOR, self::REPLY => self::MEMBER, self::LAST => self::MEMBER], 1);
        $this->message(self::WAITING, self::TOPIC, self::CATEGORY, self::MEMBER, 1);
        $this->topic(self::OTHER_TOPIC, self::CATEGORY, [5 => self::MEMBER, 6 => self::MEMBER], 2);
        $this->topic(self::CLOSED_TOPIC, self::CLOSED_CATEGORY, [7 => self::ADMIN]);

        foreach ([1 => self::TOPIC, 2 => self::OTHER_TOPIC] as $poll => $topic) {
            $this->insertRow('#__kunena_polls', ['id' => $poll, 'title' => "Poll $poll", 'threadid' => $topic, 'polltimetolive' => '1000-01-01 00:00:00']);
            $this->insertRow('#__kunena_polls_options', ['id' => $poll, 'pollid' => $poll, 'text' => 'Yes', 'votes' => 1]);
            $this->insertRow('#__kunena_polls_users', ['pollid' => $poll, 'userid' => self::MEMBER, 'votes' => 1, 'lasttime' => '2026-01-01 00:00:00', 'lastvote' => $poll]);
        }
    }

    private function message(int $id, int $topic, int $category, int $userid, int $hold = 0): void
    {
        // The subscribers were told about it already: the approval sends no mail.
        $this->insertRow('#__kunena_messages', [
            'id'   => $id, 'parent' => 0, 'thread' => $topic, 'catid' => $category, 'userid' => $userid, 'name' => "Name $userid", 'subject' => "Topic $topic",
            'time' => 1000 + $id, 'hold' => $hold, 'ip' => '', 'notified' => 1,
        ]);
        $this->insertRow('#__kunena_messages_text', ['mesid' => $id, 'message' => "Message $id"]);
    }

    /**
     * A topic with its posts (message => user).
     */
    private function topic(int $id, int $category, array $posts, int $poll = 0): void
    {
        $first = array_key_first($posts);
        $last  = array_key_last($posts);

        $this->insertRow('#__kunena_topics', [
            'id'            => $id, 'category_id' => $category, 'subject' => "Topic $id", 'hold' => 0, 'posts' => \count($posts), 'poll_id' => $poll, 'language' => '*',
            'first_post_id' => $first, 'first_post_time' => 1000 + $first, 'first_post_userid' => $posts[$first],
            'last_post_id'  => $last, 'last_post_time' => 1000 + $last, 'last_post_userid' => $posts[$last],
        ]);

        foreach ($posts as $message => $userid) {
            $this->message($message, $id, $category, $userid);
        }
    }

    private function task(string $task, int $userid, array $request, ?string $token = null): void
    {
        $this->runTask($task, $userid, $request, $token ?? ($task === 'move' ? 'post' : 'get'), 'site');
    }

    /**
     * All that the tasks change.
     */
    private function state(): array
    {
        return array_map(
            fn (string $table): array => $this->fetchAll("SELECT * FROM #__kunena_$table ORDER BY 1, 2"),
            ['topics', 'messages', 'messages_text', 'categories', 'polls_options', 'polls_users'],
        );
    }

    /**
     * The operations of the moderation log.
     */
    private function logged(): array
    {
        return array_map(static fn ($entry) => $entry->getData()['operation'], (new ReflectionProperty(KunenaLog::class, 'entries'))->getValue());
    }

    private function holds(): array
    {
        return $this->column('#__kunena_messages', 'hold');
    }

    private function threads(): array
    {
        return $this->column('#__kunena_messages', 'thread');
    }

    /**
     * Every task with a request which a moderator may do (an administrator for "permdelete").
     */
    private static function requests(): array
    {
        $topic   = ['id' => self::TOPIC, 'catid' => self::CATEGORY];
        $message = $topic + ['mesid' => self::REPLY];

        return [
            ['sticky', $topic],
            ['unsticky', $topic],
            ['lock', $topic],
            ['unlock', $topic],
            ['delete', $topic],
            ['delete', $message],
            ['undelete', $topic],
            ['undelete', $message],
            ['permdelete', $topic],
            ['permdelete', $message],
            ['approve', $topic],
            ['approve', $topic + ['mesid' => self::WAITING]],
            ['solved', $topic],
            ['answer', $message],
            ['resetvotes', $topic],
            ['reportspam', $message],
            ['move', $topic + ['targetcategory' => self::OTHER_CATEGORY]],
            ['move', $message + ['targetcategory' => self::OTHER_CATEGORY]],
        ];
    }

    public function testNoTaskRunsWithoutItsToken(): void
    {
        $before = $this->state();

        foreach (self::requests() as [$task, $request]) {
            foreach (['', 'wrong', $task === 'move' ? 'get' : 'post'] as $token) {
                $this->task($task, self::ADMIN, $request, $token);

                $this->assertOnlyMessage('COM_KUNENA_ERROR_TOKEN', 'error');
                $this->assertSame($before, $this->state(), "$task, token: $token");
            }
        }

        $this->assertSame([], $this->logged());
    }

    /**
     * A guest, a member, a moderator of another category and a banned moderator: nothing is changed, and an error is shown.
     */
    public function testWhoDoesNotModerateTheCategoryChangesNothing(): void
    {
        $before = $this->state();

        foreach ([0, self::MEMBER, self::OTHER_MODERATOR, self::BANNED_MODERATOR] as $userid) {
            foreach (self::requests() as [$task, $request]) {
                $this->task($task, $userid, $request);

                $what = "$task by $userid " . json_encode($request);
                $this->assertSame(['error'], array_column($this->messages, 1), $what);
                $this->assertSame($before, $this->state(), $what);
            }
        }

        $this->assertSame([], $this->logged());
    }

    /**
     * Not the first topic, nor a topic of the category, is taken for a number which is no topic or message.
     */
    public function testAnUnknownTopicOrMessageChangesNothing(): void
    {
        $before = $this->state();

        foreach (self::requests() as [$task, $request]) {
            foreach ([['id' => 0, 'mesid' => 0], ['id' => 99999999, 'mesid' => 0], ['id' => self::TOPIC, 'mesid' => 99999999]] as $ids) {
                if ($ids['mesid'] && !\in_array($task, ['delete', 'undelete', 'permdelete', 'approve', 'answer', 'reportspam', 'move'], true)) {
                    // The tasks of a topic do not read the number of a message.
                    continue;
                }

                $this->task($task, self::ADMIN, $ids + $request);

                $what = $task . ' ' . json_encode($ids);
                $this->assertNotContains('success', array_column($this->messages, 1), $what);
                $this->assertSame($before, $this->state(), $what);
            }
        }

        $this->assertSame([], $this->logged());
    }

    public function testStickyAndLockAreOfTheChosenTopicOnly(): void
    {
        foreach (['sticky' => ['ordering', 1], 'unsticky' => ['ordering', 0], 'lock' => ['locked', 1], 'unlock' => ['locked', 0]] as $task => [$column, $value]) {
            $this->task($task, self::MODERATOR, ['id' => self::TOPIC]);

            $this->assertSame(['success'], array_column($this->messages, 1), $task);
            $this->assertSame([self::TOPIC => $value, self::OTHER_TOPIC => 0, self::CLOSED_TOPIC => 0], $this->column('#__kunena_topics', $column), $task);
        }

        $this->assertSame([KunenaLog::LOG_TOPIC_STICKY, KunenaLog::LOG_TOPIC_UNSTICKY, KunenaLog::LOG_TOPIC_LOCK, KunenaLog::LOG_TOPIC_UNLOCK], $this->logged());
    }

    /**
     * The topic goes to the trash with its published posts, and comes back with them: the one which waited for approval still does.
     */
    public function testATopicGoesToTheTrashAndComesBack(): void
    {
        $before = $this->holds();

        $this->task('delete', self::MODERATOR, ['id' => self::TOPIC]);

        $this->assertOnlyMessage('COM_KUNENA_TOPIC_SUCCESS_DELETE', 'success');
        $this->assertGreaterThanOrEqual(2, $this->column('#__kunena_topics', 'hold')[self::TOPIC]);
        $this->assertSame([5 => 0, 6 => 0, 7 => 0], \array_slice($this->holds(), 4, null, true));
        $this->assertSame([self::CATEGORY => 1, self::OTHER_CATEGORY => 0, self::CLOSED_CATEGORY => 1], $this->column('#__kunena_categories', 'numTopics', 'parentid > 0'));
        $this->assertSame([self::CATEGORY => 2, self::OTHER_CATEGORY => 0, self::CLOSED_CATEGORY => 1], $this->column('#__kunena_categories', 'numPosts', 'parentid > 0'));

        $this->task('undelete', self::ADMIN, ['id' => self::TOPIC]);

        $this->assertOnlyMessage('COM_KUNENA_TOPIC_SUCCESS_UNDELETE', 'success');
        $this->assertSame($before, $this->holds());
        $this->assertSame([self::TOPIC => 0, self::OTHER_TOPIC => 0, self::CLOSED_TOPIC => 0], $this->column('#__kunena_topics', 'hold'));
        $this->assertSame(2, $this->column('#__kunena_categories', 'numTopics')[self::CATEGORY]);
        $this->assertSame(5, $this->column('#__kunena_categories', 'numPosts')[self::CATEGORY]);
        $this->assertSame([KunenaLog::LOG_TOPIC_DELETE, KunenaLog::LOG_TOPIC_UNDELETE], $this->logged());
    }

    /**
     * With the number of a message only that message is deleted, also when the request names a topic.
     */
    public function testOnlyTheChosenMessageGoesToTheTrash(): void
    {
        $request = ['id' => self::OTHER_TOPIC, 'mesid' => self::LAST];
        $before  = $this->holds();

        $this->task('delete', self::MODERATOR, $request);

        $this->assertOnlyMessage('COM_KUNENA_POST_SUCCESS_DELETE', 'success');
        $this->assertSame([self::LAST => 2] + $before, $this->sorted($this->holds(), self::LAST));
        $this->assertSame([self::TOPIC => 2, self::OTHER_TOPIC => 2, self::CLOSED_TOPIC => 1], $this->column('#__kunena_topics', 'posts'));
        $this->assertSame(self::REPLY, $this->column('#__kunena_topics', 'last_post_id')[self::TOPIC]);

        $this->task('undelete', self::ADMIN, $request);

        $this->assertOnlyMessage('COM_KUNENA_POST_SUCCESS_UNDELETE', 'success');
        $this->assertSame($before, $this->holds());
        $this->assertSame([self::TOPIC => 3, self::OTHER_TOPIC => 2, self::CLOSED_TOPIC => 1], $this->column('#__kunena_topics', 'posts'));
    }

    /**
     * The list with one key first (assertSame() compares the order of the keys too).
     */
    private function sorted(array $values, int $first): array
    {
        return [$first => $values[$first]] + $values;
    }

    /**
     * What is deleted for good is the work of an administrator, and of the moderators when the option lets them.
     */
    public function testAModeratorDeletesNothingForGoodWithoutTheOption(): void
    {
        $before = $this->state();

        foreach ([[], ['mesid' => self::REPLY]] as $message) {
            $this->task('permdelete', self::MODERATOR, ['id' => self::TOPIC] + $message);

            $this->assertOnlyMessage('COM_KUNENA_POST_ERROR_DELETE_REPLY_AFTER', 'error');
            $this->assertSame($before, $this->state());
        }

        $this->assertSame([], $this->logged());
    }

    /**
     * With the deleted posts for the administrators only, a moderator who may delete for good does not destroy one of them.
     */
    public function testAModeratorDeletesNoPostForGoodWhichHeMayNotSee(): void
    {
        KunenaFactory::getConfig()->moderatorPermDelete = 1;
        KunenaFactory::getConfig()->modSeeDeleted       = 0;
        $this->task('delete', self::MODERATOR, ['id' => self::TOPIC, 'mesid' => self::REPLY]);
        $before = $this->state();

        $this->task('permdelete', self::MODERATOR, ['id' => self::TOPIC, 'mesid' => self::REPLY]);

        $this->assertOnlyMessage('COM_KUNENA_NO_ACCESS', 'error');
        $this->assertSame($before, $this->state());

        // One which he may see goes, as the option says.
        $this->task('permdelete', self::MODERATOR, ['id' => self::TOPIC, 'mesid' => self::LAST]);

        $this->assertOnlyMessage('COM_KUNENA_POST_SUCCESS_DELETE', 'success');
    }

    public function testOnlyTheChosenMessageAndThenTheChosenTopicAreDeletedForGood(): void
    {
        $this->task('permdelete', self::ADMIN, ['id' => self::OTHER_TOPIC, 'mesid' => self::REPLY]);

        $this->assertOnlyMessage('COM_KUNENA_POST_SUCCESS_DELETE', 'success');
        $this->assertSame([1, 3, 4, 5, 6, 7], array_keys($this->threads()));
        $this->assertSame([self::TOPIC => 2, self::OTHER_TOPIC => 2, self::CLOSED_TOPIC => 1], $this->column('#__kunena_topics', 'posts'));

        $this->task('permdelete', self::ADMIN, ['id' => self::TOPIC]);

        $this->assertOnlyMessage('COM_KUNENA_TOPIC_SUCCESS_DELETE', 'success');
        $this->assertSame([5 => self::OTHER_TOPIC, 6 => self::OTHER_TOPIC, 7 => self::CLOSED_TOPIC], $this->threads());
        $this->assertSame([5, 6, 7], array_map(intval(...), array_column($this->fetchAll('SELECT mesid FROM #__kunena_messages_text ORDER BY mesid'), 'mesid')));
        $this->assertSame([self::OTHER_TOPIC => 2, self::CLOSED_TOPIC => 1], $this->column('#__kunena_topics', 'posts'));
        $this->assertSame([2 => 2], $this->column('#__kunena_polls', 'threadid'), 'The poll of the other topic stays.');
        $this->assertSame(1, $this->column('#__kunena_categories', 'numTopics')[self::CATEGORY]);
        $this->assertSame(2, $this->column('#__kunena_categories', 'numPosts')[self::CATEGORY]);
        $this->assertSame([KunenaLog::LOG_POST_DESTROY, KunenaLog::LOG_TOPIC_DESTROY], $this->logged());
    }

    public function testOnlyTheChosenMessageIsApproved(): void
    {
        $this->message(8, self::TOPIC, self::CATEGORY, self::MEMBER, 1);

        $this->task('approve', self::MODERATOR, ['id' => self::TOPIC, 'mesid' => self::WAITING]);

        $this->assertOnlyMessage('COM_KUNENA_MODERATE_APPROVE_SUCCESS', 'success');
        $this->assertSame([1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0, 6 => 0, 7 => 0, 8 => 1], $this->holds());
        $this->assertSame(4, $this->column('#__kunena_topics', 'posts')[self::TOPIC]);

        // Once more: it does not wait any more.
        $before = $this->state();
        $this->task('approve', self::MODERATOR, ['id' => self::TOPIC, 'mesid' => self::WAITING]);

        $this->assertOnlyMessage('COM_KUNENA_MODERATE_APPROVE_NOT_WAITING', 'notice');
        $this->assertSame($before, $this->state());
        $this->assertSame([KunenaLog::LOG_POST_APPROVE], $this->logged());
    }

    /**
     * A reply which waits for its date (scheduled by its author, not held for review) is for no moderator: the button of the
     * approval published it at once, before the date which its author chose, and told the subscribers. The queue of the
     * moderation already leaves it out.
     */
    public function testAReplyWhichWaitsForItsDateIsNotApproved(): void
    {
        $this->getDBDriver()->setQuery('UPDATE #__kunena_messages SET scheduled_time = ' . (time() + 86400) . ', scheduled_review = 0 WHERE id = ' . self::WAITING)->execute();
        $before = $this->state();

        $this->task('approve', self::MODERATOR, ['id' => self::TOPIC, 'mesid' => self::WAITING]);

        $this->assertOnlyMessage('COM_KUNENA_MODERATE_APPROVE_NOT_WAITING', 'notice');
        $this->assertSame($before, $this->state());
        $this->assertSame([], $this->logged());
    }

    public function testATopicMovesWithAllItsMessagesAndNoOthers(): void
    {
        $this->task('move', self::MODERATOR, ['id' => self::TOPIC, 'targetcategory' => self::OTHER_CATEGORY]);

        $this->assertOnlyMessage('COM_KUNENA_ACTION_TOPIC_SUCCESS_MOVE', 'success');
        $this->assertSame([self::TOPIC => self::OTHER_CATEGORY, self::OTHER_TOPIC => self::CATEGORY, self::CLOSED_TOPIC => self::CLOSED_CATEGORY], $this->column('#__kunena_topics', 'category_id'));
        $this->assertSame([1 => 3, 2 => 3, 3 => 3, 4 => 3, 5 => 2, 6 => 2, 7 => 4], $this->column('#__kunena_messages', 'catid'));
        $this->assertSame([self::CATEGORY => 1, self::OTHER_CATEGORY => 1, self::CLOSED_CATEGORY => 1], $this->column('#__kunena_categories', 'numTopics', 'parentid > 0'));
        $this->assertSame([KunenaLog::LOG_TOPIC_MODERATE], $this->logged());
    }

    /**
     * A moderator moves nothing to where they may not read or write: the posts would be out of their hands.
     */
    public function testATopicIsNotMovedWhereTheModeratorMayNotWrite(): void
    {
        $this->insertRow('#__kunena_categories', ['id' => 5, 'parentid' => self::SECTION, 'name' => 'Locked', 'alias' => '5-locked', 'locked' => 1] + self::category());
        $before = $this->state();

        $targets = [
            'a category which they may not read' => ['targetcategory' => self::CLOSED_CATEGORY],
            'a topic which they may not read'    => ['targettopic' => self::CLOSED_TOPIC],
            'a locked category'                  => ['targetcategory' => 5],
            'a category which is not there'      => ['targetcategory' => 99999999],
            'a topic which is not there'         => ['targettopic' => 99999999],
            'no category'                        => [],
        ];

        foreach ($targets as $what => $target) {
            foreach ([[], ['mesid' => self::REPLY]] as $message) {
                $this->task('move', self::MODERATOR, ['id' => self::TOPIC] + $message + $target);

                $this->assertSame(['error'], array_column($this->messages, 1), $what);
                $this->assertSame($before, $this->state(), $what);
            }
        }

        $this->assertSame([], $this->logged());
    }

    /**
     * One message, or it and the newer ones, go to another topic; without a chosen topic nothing is split off.
     */
    public function testTheChosenMessageMovesAloneOrWithTheNewerOnes(): void
    {
        $before = $this->state();

        $this->task('move', self::MODERATOR, ['id' => self::TOPIC, 'mesid' => self::REPLY, 'targettopic' => -2, 'targetcategory' => self::OTHER_CATEGORY]);
        $this->assertOnlyMessage('COM_KUNENA_MODERATION_NOTHING_CHANGED', 'notice');

        $this->task('move', self::MODERATOR, ['id' => self::TOPIC, 'mesid' => self::REPLY, 'targettopic' => -1, 'targetid' => 0]);
        $this->assertOnlyMessage('COM_KUNENA_MODERATION_NO_TARGET_ID', 'notice');
        $this->assertSame($before, $this->state());

        $this->task('move', self::MODERATOR, ['id' => self::TOPIC, 'mesid' => self::REPLY, 'targettopic' => -1, 'targetid' => self::OTHER_TOPIC, 'mode' => 'selected']);

        $this->assertSame([1 => 1, 2 => 2, 3 => 1, 4 => 1, 5 => 2, 6 => 2, 7 => 3], $this->threads());
        $this->assertSame([self::TOPIC => 2, self::OTHER_TOPIC => 3, self::CLOSED_TOPIC => 1], $this->column('#__kunena_topics', 'posts'));

        $this->task('move', self::MODERATOR, ['id' => self::TOPIC, 'mesid' => self::LAST, 'targettopic' => self::OTHER_TOPIC, 'mode' => 'newer']);

        $this->assertSame([1 => 1, 2 => 2, 3 => 2, 4 => 2, 5 => 2, 6 => 2, 7 => 3], $this->threads());
        $this->assertSame([self::TOPIC => 1, self::OTHER_TOPIC => 4, self::CLOSED_TOPIC => 1], $this->column('#__kunena_topics', 'posts'));
        $this->assertSame([KunenaLog::LOG_POST_MODERATE, KunenaLog::LOG_POST_MODERATE], $this->logged());
    }

    public function testOnlyTheVotesOfThePollOfTheTopicAreReset(): void
    {
        // The shadow of a moved topic keeps the poll: its votes are not reset through it.
        $this->insertRow('#__kunena_topics', ['id' => 9, 'category_id' => self::OTHER_CATEGORY, 'subject' => 'Shadow', 'moved_id' => self::TOPIC, 'poll_id' => 1]);
        $before = $this->state();

        $this->task('resetvotes', self::OTHER_MODERATOR, ['id' => 9]);

        $this->assertOnlyMessage('COM_KUNENA_NO_ACCESS', 'error');
        $this->assertSame($before, $this->state());

        $this->task('resetvotes', self::MODERATOR, ['id' => self::TOPIC]);

        $this->assertOnlyMessage('COM_KUNENA_TOPIC_VOTE_RESET_SUCCESS', 'success');
        $this->assertSame([1 => 0, 2 => 1], $this->column('#__kunena_polls_options', 'votes'));
        $this->assertSame([2 => self::MEMBER], $this->column('#__kunena_polls_users', 'userid', '1', 'pollid'));
    }

    /**
     * A topic without a poll (an old link, a poll which was removed): the moderator is told so, and the moderation log gets no
     * entry. The task said "Votes reset" and logged it, though resetvotes() had done nothing.
     */
    public function testTheVotesOfATopicWithoutAPollAreNotReset(): void
    {
        $this->topic(9, self::CATEGORY, [10 => self::MEMBER]);
        $before = $this->state();

        $this->task('resetvotes', self::MODERATOR, ['id' => 9]);

        $this->assertOnlyMessage('COM_KUNENA_LIB_TOPIC_AUTHORISE_FAILED_NO_POLL', 'error');
        $this->assertSame($before, $this->state());
        $this->assertSame([], $this->logged());
    }

    /**
     * The author of the topic accepts an answer and takes it back; a moderator does it too, the author of the answer does not.
     */
    public function testTheAnswerOfTheTopicIsChosenByItsAuthor(): void
    {
        $answer = fn (): array => $this->fetchAll('SELECT answer_id, icon_id FROM #__kunena_topics WHERE id = ' . self::TOPIC)[0];

        $this->task('answer', self::AUTHOR, ['mesid' => self::REPLY]);
        $this->assertEquals(['answer_id' => self::REPLY, 'icon_id' => KunenaTopic::ICON_SOLVED], $answer());

        $this->task('answer', self::MEMBER, ['mesid' => self::LAST]);
        $this->assertOnlyMessage('COM_KUNENA_NO_ACCESS', 'error');
        $this->assertEquals(['answer_id' => self::REPLY, 'icon_id' => KunenaTopic::ICON_SOLVED], $answer());

        // "Not solved" takes the answer away too.
        $this->task('solved', self::MODERATOR, ['id' => self::TOPIC]);
        $this->assertOnlyMessage('COM_KUNENA_TOPIC_MARKED_NOT_SOLVED', 'success');
        $this->assertEquals(['answer_id' => 0, 'icon_id' => 0], $answer());

        // Not any more in a category which the author may not read.
        $this->getDBDriver()->setQuery('UPDATE #__kunena_topics SET first_post_userid = ' . self::AUTHOR . ' WHERE id = ' . self::CLOSED_TOPIC)->execute();
        $this->message(8, self::CLOSED_TOPIC, self::CLOSED_CATEGORY, self::MEMBER);

        foreach (['solved' => ['id' => self::CLOSED_TOPIC], 'answer' => ['mesid' => 8]] as $task => $request) {
            $this->task($task, self::AUTHOR, $request);
            $this->assertSame(['error'], array_column($this->messages, 1), $task);
            $this->assertSame([self::TOPIC => 0, self::OTHER_TOPIC => 0, self::CLOSED_TOPIC => 0], $this->column('#__kunena_topics', 'icon_id'), $task);
        }
    }

    /**
     * "Accept" and "Mark as solved" from a page which was opened before somebody else did it: they took the answer away.
     */
    public function testWhatIsDoneAlreadyIsNotUndone(): void
    {
        $answer = fn (): array => $this->fetchAll('SELECT answer_id, icon_id FROM #__kunena_topics WHERE id = ' . self::TOPIC)[0];
        $chosen = ['answer_id' => self::REPLY, 'icon_id' => KunenaTopic::ICON_SOLVED];

        $this->task('answer', self::AUTHOR, ['mesid' => self::REPLY, 'on' => 1]);
        $this->assertEquals($chosen, $answer());
        $this->task('answer', self::MODERATOR, ['mesid' => self::REPLY, 'on' => 1]);
        $this->assertOnlyMessage('COM_KUNENA_TOPIC_ANSWER_ACCEPTED', 'success');
        $this->assertEquals($chosen, $answer());
        $this->task('solved', self::MODERATOR, ['id' => self::TOPIC, 'on' => 1]);
        $this->assertOnlyMessage('COM_KUNENA_TOPIC_MARKED_SOLVED', 'success');
        $this->assertEquals($chosen, $answer());

        // Not solved, twice.
        foreach ([1, 2] as $time) {
            $this->task('solved', self::MODERATOR, ['id' => self::TOPIC, 'on' => 0]);
            $this->assertOnlyMessage('COM_KUNENA_TOPIC_MARKED_NOT_SOLVED', 'success');
            $this->assertEquals(['answer_id' => 0, 'icon_id' => 0], $answer(), "time $time");
        }
    }

    /**
     * Another moderator moved the topic meanwhile, with a link in the old category: the form moved the link, and told that the topic was moved.
     */
    public function testAFormFromBeforeAMoveDoesNotMoveTheLink(): void
    {
        $this->insertRow('#__kunena_topics', ['id' => 9, 'category_id' => self::CATEGORY, 'subject' => 'Topic 1', 'hold' => 0, 'moved_id' => self::TOPIC, 'language' => '*',
            'first_post_id' => self::FIRST, 'first_post_time' => 1001, 'first_post_userid' => self::AUTHOR]);

        $this->task('move', self::MODERATOR, ['id' => 9, 'targetcategory' => self::OTHER_CATEGORY]);

        $this->assertOnlyMessage('COM_KUNENA_MODERATION_NOTHING_CHANGED', 'notice');
        $this->assertSame(self::CATEGORY, $this->column('#__kunena_topics', 'category_id')[9]);
    }

    /**
     * Another moderator moved the topic without a link meanwhile: a form from before it, in which only the subject was changed, moved it back.
     */
    public function testAFormFromBeforeAMoveDoesNotMoveTheTopicBack(): void
    {
        $this->task('move', self::ADMIN, ['id' => self::TOPIC, 'targetcategory' => self::OTHER_CATEGORY, 'catid' => self::CATEGORY]);
        $this->assertSame(self::OTHER_CATEGORY, $this->column('#__kunena_topics', 'category_id')[self::TOPIC]);

        $this->task('move', self::ADMIN, ['id' => self::TOPIC, 'targetcategory' => self::CATEGORY, 'catid' => self::CATEGORY, 'subject' => 'Better']);

        $this->assertSame([self::OTHER_CATEGORY, 'Better'], array_values($this->fetchAll('SELECT category_id, subject FROM #__kunena_topics WHERE id = ' . self::TOPIC)[0]));
    }

    /**
     * The same delete, restore or approval sent twice (a double click, two moderators): both requests read the state from before, and both
     * changed the counts of the topic and of the category.
     */
    public function testTheSameChangeSentTwiceCountsOnce(): void
    {
        $load = function (string $helper, int $id): object {
            // As another request: nothing is in memory.
            foreach ([KunenaMessageHelper::class, KunenaTopicHelper::class] as $class) {
                $this->replace($class, '_instances', []);
            }

            return $helper::get($id);
        };
        $counts = fn (): array => [
            (int) $this->fetchAll('SELECT posts FROM #__kunena_topics WHERE id = ' . self::TOPIC)[0]['posts'],
            (int) $this->fetchAll('SELECT numTopics FROM #__kunena_categories WHERE id = ' . self::CATEGORY)[0]['numTopics'],
            (int) $this->fetchAll('SELECT numPosts FROM #__kunena_categories WHERE id = ' . self::CATEGORY)[0]['numPosts'],
        ];

        foreach ([[KunenaMessageHelper::class, self::REPLY, 2, [2, 2, 4]], [KunenaMessageHelper::class, self::REPLY, 0, [3, 2, 5]], [KunenaMessageHelper::class, self::WAITING, 0, [4, 2, 6]], [KunenaTopicHelper::class, self::TOPIC, 3, [4, 1, 2]], [KunenaTopicHelper::class, self::TOPIC, 0, [4, 2, 6]]] as [$helper, $id, $hold, $expected]) {
            $second = $load($helper, $id);
            $first  = $load($helper, $id);

            $this->assertTrue($first->publish($hold));
            $this->assertTrue($second->publish($hold));
            $this->assertSame($expected, $counts(), "$helper $id to $hold");
        }
    }

    /**
     * A page which was opened before the topic was moved: the lock and the sticky were of the link in the old category, and told as done.
     */
    public function testAPageFromBeforeAMoveChangesTheTopicNotTheLink(): void
    {
        $this->insertRow('#__kunena_topics', ['id' => 9, 'category_id' => self::CATEGORY, 'subject' => 'Topic 1', 'hold' => 0, 'moved_id' => self::TOPIC, 'language' => '*',
            'params' => '']);
        $values = fn (int $id): array => array_map(intval(...), $this->fetchAll('SELECT locked, ordering FROM #__kunena_topics WHERE id = ' . $id)[0]);

        foreach (['lock' => ['locked' => 1, 'ordering' => 0], 'sticky' => ['locked' => 1, 'ordering' => 1], 'unlock' => ['locked' => 0, 'ordering' => 1], 'unsticky' => ['locked' => 0, 'ordering' => 0]] as $task => $expected) {
            $this->task($task, self::MODERATOR, ['id' => 9, 'catid' => self::CATEGORY]);

            $this->assertSame($expected, $values(self::TOPIC), $task);
            $this->assertSame(['locked' => 0, 'ordering' => 0], $values(9), $task);
        }
    }

    /**
     * A reply which is posted while a moderator locks the topic: the save of the lock wrote the count and the last post from before it.
     */
    public function testTheLockKeepsAReplyOfTheMeantime(): void
    {
        foreach (['lock' => 'locked', 'sticky' => 'ordering'] as $change => $column) {
            $this->replace(KunenaTopicHelper::class, '_instances', []);
            $topic = KunenaTopicHelper::get(self::OTHER_TOPIC);
            $this->getDBDriver()->setQuery('UPDATE #__kunena_topics SET posts = posts + 1, last_post_id = last_post_id + 10 WHERE id = ' . self::OTHER_TOPIC)->execute();
            $select = "SELECT posts, last_post_id, $column AS changed FROM #__kunena_topics WHERE id = " . self::OTHER_TOPIC;
            $row    = $this->fetchAll($select)[0];

            $this->assertTrue($topic->{$change}(1));
            $this->assertEquals(['changed' => 1] + $row, $this->fetchAll($select)[0], $change);
        }
    }

    /**
     * Smart Search is told of the messages of a topic which is deleted or restored, in their new state: it kept the posts of a deleted topic.
     */
    public function testTheSearchIsToldOfTheMessagesOfADeletedTopic(): void
    {
        $told = [];
        Factory::getContainer()->get(DispatcherInterface::class)->addListener('onKunenaAfterSave', static function ($event) use (&$told): void {
            $row = $event->getArgument(1) ?? $event->getArgument('subject');

            if ($row instanceof TableKunenaMessages) {
                $told[(int) $row->id] = (int) $row->hold;
            }
        });

        foreach (['delete' => 3, 'undelete' => 0] as $task => $hold) {
            $told = [];
            $this->task($task, self::ADMIN, ['id' => self::TOPIC]);

            $this->assertSame([self::FIRST => $hold, self::REPLY => $hold, self::LAST => $hold, self::WAITING => 1], $told, $task);
        }
    }

    /**
     * A subject which is longer than the column (255 bytes), for all the messages too: the new topic was saved with a cut one, the messages
     * were refused by the database, and an empty topic stayed in the target category.
     */
    public function testAMoveWithALongSubjectForAllTheMessages(): void
    {
        $long = str_repeat('主', 90);

        $this->runTask('move', self::ADMIN, [
            'id'           => self::TOPIC, 'mesid' => 0, 'targetcategory' => self::OTHER_CATEGORY, 'targettopic' => 0, 'mode' => 'move', 'subject' => $long,
            'changesubject' => 1, 'shadow' => 1,
        ], 'post', 'site');

        $rows = $this->fetchAll('SELECT DISTINCT m.catid, m.subject FROM #__kunena_messages AS m WHERE m.id IN (1, 2, 3)');
        $this->assertSame([[(string) self::OTHER_CATEGORY, str_repeat('主', 85)]], array_map(static fn (array $row): array => array_map(strval(...), array_values($row)), $rows), json_encode($this->messages));
        $this->assertSame([], $this->fetchAll('SELECT t.id FROM #__kunena_topics AS t LEFT JOIN #__kunena_messages AS m ON m.thread = t.id WHERE m.id IS NULL AND t.moved_id = 0'));
    }
}
