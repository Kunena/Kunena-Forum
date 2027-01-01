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

use Joomla\CMS\Factory;
use Joomla\Event\DispatcherInterface;
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Database\KunenaTransaction;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageHelper;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;
use Kunena\Forum\Libraries\Forum\Topic\User\KunenaTopicUserHelper;
use Kunena\Forum\Libraries\Forum\Topic\User\Read\KunenaTopicUserReadHelper;
use Kunena\Forum\Libraries\Log\KunenaLog;
use Kunena\Forum\Libraries\Template\KunenaTemplate;
use Kunena\Forum\Site\Controllers\TopicController;
use Kunena\Tests\Integration\Component\ControllerTestCase;
use Kunena\Tests\Integration\Component\FailingQueryDriver;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * A merge, a move or a split which fails or is stopped at any of its queries has changed nothing: the poll with its votes, the ratings and the
 * subscriptions stayed at the emptied topic, and Diagnostics deleted the poll later.
 */
final class TopicMoveAllOrNothingTest extends ControllerTestCase
{
    private const int MODERATOR = 10;

    private const int AUTHOR = 20;

    private const array TABLES = [
        'topics' => 'id', 'messages' => 'id', 'polls' => 'id', 'polls_users' => 'pollid, userid', 'user_topics' => 'topic_id, user_id',
        'user_read' => 'topic_id, user_id', 'rate' => 'topic_id, userid', 'categories' => 'id',
    ];

    protected array $settings = ['logModeration' => 0];

    protected function controller(): string
    {
        return TopicController::class;
    }

    protected function setUp(): void
    {
        parent::setUp();

        $template         = $this->createStub(KunenaTemplate::class);
        $template->params = new Registry(['disableEmoticons' => '1']);
        $template->method('getUserTopicIcons')->willReturn([]);
        $this->replace(KunenaTemplate::class, '_instances', ['agora' => $template]);
        $this->replace(KunenaLog::class, 'entries', []);
        $this->replace(KunenaLog::class, 'flushRegistered', true);
        $this->user(self::MODERATOR);
        $this->user(self::AUTHOR);
        $this->insertRow('#__kunena_user_categories', ['user_id' => self::MODERATOR, 'category_id' => 0, 'role' => 2, 'params' => '']);
        $this->superUsers = [self::MODERATOR];
    }

    private function forum(): void
    {
        foreach (array_keys(self::TABLES) as $table) {
            if ($table !== 'categories') {
                $this->getDBDriver()->setQuery("DELETE FROM #__kunena_$table")->execute();
            }
        }

        $this->getDBDriver()->setQuery('DELETE FROM #__kunena_messages_text')->execute();

        foreach ([1 => [1, 2, 3], 2 => [4]] as $topic => $messages) {
            $this->insertRow('#__kunena_topics', [
                'id'            => $topic, 'category_id' => $topic === 1 ? self::CATEGORY : self::OTHER_CATEGORY, 'subject' => "Topic $topic", 'hold' => 0, 'posts' => \count($messages),
                'language'      => '*', 'poll_id' => $topic === 1 ? 7 : 0, 'rating' => $topic === 1 ? 4 : 0, 'first_post_id' => min($messages), 'first_post_time' => 1000 + min($messages),
                'first_post_userid' => self::AUTHOR, 'last_post_id' => max($messages), 'last_post_time' => 1000 + max($messages), 'last_post_userid' => self::AUTHOR,
            ]);

            foreach ($messages as $id) {
                $this->insertRow('#__kunena_messages', [
                    'id'      => $id, 'parent' => $id === min($messages) ? 0 : min($messages), 'thread' => $topic, 'catid' => $topic === 1 ? self::CATEGORY : self::OTHER_CATEGORY,
                    'userid'  => self::AUTHOR, 'subject' => "Topic $topic", 'name' => 'Author', 'time' => 1000 + $id, 'hold' => 0, 'ip' => '', 'notified' => 1,
                ]);
                $this->insertRow('#__kunena_messages_text', ['mesid' => $id, 'message' => "Message $id"]);
            }

            $last = max($messages);
            $this->getDBDriver()->setQuery('UPDATE #__kunena_categories SET numTopics = 1, numPosts = ' . \count($messages) . ", last_topic_id = $topic, last_post_id = $last, last_post_time = "
                . (1000 + $last) . ' WHERE id = ' . ($topic === 1 ? self::CATEGORY : self::OTHER_CATEGORY))->execute();
        }

        $this->insertRow('#__kunena_polls', ['id' => 7, 'title' => 'Poll', 'threadid' => 1]);
        $this->insertRow('#__kunena_polls_users', ['pollid' => 7, 'userid' => self::AUTHOR, 'votes' => 1, 'lastvote' => 1]);
        $this->insertRow('#__kunena_rate', ['id' => 1, 'topic_id' => 1, 'userid' => self::AUTHOR, 'rate' => 4, 'time' => '2026-01-01 00:00:00']);
        $this->insertRow('#__kunena_user_topics', ['user_id' => self::AUTHOR, 'topic_id' => 1, 'category_id' => self::CATEGORY, 'posts' => 3, 'subscribed' => 1, 'favorite' => 1, 'owner' => 1]);
        $this->insertRow('#__kunena_user_read', ['user_id' => self::AUTHOR, 'topic_id' => 1, 'category_id' => self::CATEGORY, 'message_id' => 3, 'time' => 1003]);
        $this->nextRequest();
    }

    private function nextRequest(): void
    {
        foreach ([KunenaMessageHelper::class => ['_instances'], KunenaTopicHelper::class => ['_instances'], KunenaTopicUserHelper::class => ['_instances', '_topics'], KunenaTopicUserReadHelper::class => ['_instances', '_topics']] as $class => $names) {
            foreach ($names as $name) {
                $this->replace($class, $name, []);
            }
        }

        $this->replace(KunenaCategoryHelper::class, '_instances', []);
        KunenaCategoryHelper::initialize();
    }

    /**
     * The rows of the forum; the numbers of new topics are counted from the first one.
     */
    private function state(): array
    {
        $new  = (int) ($this->fetchAll('SELECT MAX(id) AS id FROM #__kunena_topics WHERE id > 2')[0]['id'] ?? 0);
        $rows = [];

        foreach (self::TABLES as $table => $order) {
            foreach ($this->fetchAll("SELECT * FROM #__kunena_$table ORDER BY $order") as $row) {
                foreach (['id', 'thread', 'threadid', 'topic_id', 'moved_id', 'last_topic_id'] as $column) {
                    if ($new && isset($row[$column]) && (int) $row[$column] === $new) {
                        $row[$column] = 'new';
                    }
                }

                $rows[$table][] = $row;
            }
        }

        return $rows;
    }

    public static function moves(): array
    {
        return [
            'a merge'            => [['id' => 1, 'targettopic' => 2]],
            'a move with a link' => [['id' => 1, 'targetcategory' => self::OTHER_CATEGORY, 'shadow' => 1]],
            'a move'             => [['id' => 1, 'targetcategory' => self::OTHER_CATEGORY]],
            'a split'            => [['mesid' => 1, 'mode' => 'selected', 'targetcategory' => self::OTHER_CATEGORY]],
        ];
    }

    #[DataProvider('moves')]
    public function testAMoveWhichFailsHasChangedNothing(array $request): void
    {
        $driver = FailingQueryDriver::install($this->getDBDriver());
        $this->forum();
        $before = $this->state();

        // Which query fails, for the whole move first none.
        $driver->pattern = '/^\s*(INSERT|UPDATE|DELETE)/';
        $driver->at      = PHP_INT_MAX;
        $this->runTask('move', self::MODERATOR, $request, 'post', 'site');
        $after  = $this->state();
        $writes = $driver->seen;
        $this->assertNotEquals($before, $after);
        $this->assertGreaterThan(5, $writes);
        $partly = [];

        foreach (['one query fails' => [1, false], 'the request ends' => [PHP_INT_MAX - 1000, false], 'a deadlock' => [1, true]] as $how => [$times, $undone]) {
            for ($at = 1; $at <= $writes; $at++) {
                $driver->pattern = '';
                $this->forum();
                [$driver->pattern, $driver->seen, $driver->at, $driver->times, $driver->undone] = ['/^\s*(INSERT|UPDATE|DELETE)/', 0, $at, $times, $undone];
                $this->messages = [];

                $this->runTask('move', self::MODERATOR, $request, 'post', 'site');
                $driver->pattern = '';
                $state           = $this->state();
                $told            = \in_array('error', array_column($this->messages, 1), true);

                if ($state != ($told ? $before : $after)) {
                    $partly[] = "$how at write $at of $writes" . ($told ? '' : ', nothing told');
                }
            }
        }

        $this->assertSame([], $partly);
    }

    /**
     * The index of Smart Search empties tables, and that stores the first half of the move: the plugins hear of it at the end.
     */
    public function testThePluginsHearOfAMoveWhenItIsStored(): void
    {
        $this->forum();
        $heard = [];
        Factory::getContainer()->get(DispatcherInterface::class)->addListener('onKunenaAfterSave', static function () use (&$heard): void {
            $heard[] = KunenaTransaction::isOpen();
        });

        $this->runTask('move', self::MODERATOR, ['id' => 1, 'targettopic' => 2], 'post', 'site');

        $this->assertNotEmpty($heard);
        $this->assertNotContains(true, $heard);
    }
}
