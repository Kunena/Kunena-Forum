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

use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Cache\Controller\OutputController;
use Joomla\CMS\Factory;
use Kunena\Forum\Libraries\Integration\KunenaPrivate;
use Kunena\Forum\Libraries\Template\KunenaTemplate;
use Kunena\Forum\Site\Controllers\TopicController;
use Kunena\Tests\Integration\Component\ControllerTestCase;

/**
 * The tasks of the readers of a topic (TopicReaderTrait), in the database: a reader changes his own subscriptions only, and those of
 * the topics which he may read.
 */
final class TopicReaderTraitTest extends ControllerTestCase
{
    private const int READER = 20;

    private const int OTHER = 21;

    private const int TOPIC = 1;

    private const int CLOSED_TOPIC = 2;

    protected array $settings = ['allowSubscriptions' => 1, 'allowFavorites' => 1];

    protected function controller(): string
    {
        return TopicController::class;
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->user(self::READER);
        $this->user(self::OTHER);

        foreach ([self::TOPIC => self::CATEGORY, self::CLOSED_TOPIC => self::CLOSED_CATEGORY] as $id => $category) {
            $this->insertRow('#__kunena_topics', [
                'id'            => $id, 'category_id' => $category, 'subject' => "Topic $id", 'hold' => 0, 'posts' => 1, 'language' => '*',
                'first_post_id' => $id, 'first_post_time' => 1000, 'first_post_userid' => self::OTHER,
                'last_post_id'  => $id, 'last_post_time' => 1000, 'last_post_userid' => self::OTHER,
            ]);

            foreach ([self::READER, self::OTHER] as $userid) {
                $this->insertRow('#__kunena_user_topics', ['user_id' => $userid, 'topic_id' => $id, 'category_id' => $category, 'subscribed' => 1, 'favorite' => 1, 'params' => '']);
            }
        }
    }

    /**
     * The topics which a user follows.
     */
    private function subscribed(int $userid): array
    {
        return array_keys(array_filter($this->column('#__kunena_user_topics', 'subscribed', "user_id = $userid", 'topic_id')));
    }

    public function testAReaderEndsHisOwnSubscriptionOnly(): void
    {
        // The user in the request is nobody whose subscription ends.
        $this->runTask('unsubscribe', self::READER, ['id' => self::TOPIC, 'catid' => self::CATEGORY, 'userid' => self::OTHER, 'uid' => self::OTHER], 'get', 'site');

        $this->assertOnlyMessage('COM_KUNENA_POST_UNSUBSCRIBED_TOPIC', 'success');
        $this->assertSame([self::CLOSED_TOPIC], $this->subscribed(self::READER));
        $this->assertSame([self::TOPIC, self::CLOSED_TOPIC], $this->subscribed(self::OTHER));
    }

    public function testNothingChangesWithoutTheTokenOrTheRightToRead(): void
    {
        foreach ([['unsubscribe', self::TOPIC, ''], ['unsubscribe', self::TOPIC, 'wrong'], ['unsubscribe', self::CLOSED_TOPIC, 'get'], ['unfavorite', self::CLOSED_TOPIC, 'get']] as [$task, $topic, $token]) {
            $before = $this->fetchAll('SELECT * FROM #__kunena_user_topics ORDER BY 1, 2');
            $this->runTask($task, self::READER, ['id' => $topic], $token, 'site');

            $this->assertSame(['error'], array_column($this->messages, 1), "$task of $topic");
            $this->assertSame($before, $this->fetchAll('SELECT * FROM #__kunena_user_topics ORDER BY 1, 2'), "$task of $topic");
        }
    }

    /**
     * The link of a mail works without a login: its signature says whose subscription it ends.
     */
    public function testTheLinkOfAMailNeedsItsOwnSignature(): void
    {
        foreach (['', str_repeat('0', 64)] as $signature) {
            foreach ([0, self::READER] as $userid) {
                $this->runTask('unsubscribemail', $userid, ['type' => 'topic', 'id' => self::TOPIC, 'uid' => self::OTHER, 'sig' => $signature], 'post', 'site');

                $this->assertOnlyMessage('COM_KUNENA_EMAIL_UNSUBSCRIBE_INVALID', 'error');
                $this->assertSame([self::TOPIC, self::CLOSED_TOPIC], $this->subscribed(self::OTHER));
            }
        }
    }

    /**
     * A report within the time of the flood protection is refused, and what was written goes back into the form of the report.
     */
    public function testAReportWhichComesTooSoonKeepsItsText(): void
    {
        $this->setting(['reportMsg' => 1, 'userReport' => 1, 'floodProtection' => 30]);
        $this->insertRow('#__kunena_messages', ['id' => self::TOPIC, 'thread' => self::TOPIC, 'catid' => self::CATEGORY, 'userid' => self::OTHER, 'name' => 'x', 'subject' => 'Topic 1', 'hold' => 0, 'time' => 1000]);
        $this->insertRow('#__kunena_messages_text', ['mesid' => self::TOPIC, 'message' => 'Text']);

        $this->replace(KunenaTemplate::class, '_instances', ['agora' => $this->createStub(KunenaTemplate::class)]);

        $cache = $this->createStub(OutputController::class);
        $cache->method('get')->willReturn((string) time());
        $factory = $this->createStub(CacheControllerFactoryInterface::class);
        $factory->method('createCacheController')->willReturn($cache);
        Factory::getContainer()->set(CacheControllerFactoryInterface::class, $factory);

        $this->runTask('report', self::READER, ['id' => self::TOPIC, 'mesid' => self::TOPIC, 'catid' => self::CATEGORY, 'reason' => 'Spam', 'text' => 'Look <here>'], 'post', 'site');

        $this->assertSame(['mesid' => self::TOPIC, 'id' => self::TOPIC, 'reason' => 'Spam', 'text' => 'Look <here>'], $this->userState['com_kunena.reportfields'] ?? null);
        $this->assertStringContainsString('layout=report', (string) $this->redirect);
    }

    /**
     * Only the moderators of the whole forum did not have to wait: the moderator of the category could not report two posts in a row.
     */
    public function testAModeratorOfTheCategoryDoesNotWaitBetweenReports(): void
    {
        $this->insertRow('#__kunena_user_categories', ['user_id' => self::READER, 'category_id' => self::CATEGORY, 'role' => 1]);
        $this->testAReportWhichComesTooSoonKeepsItsText();

        $this->assertNotContains('COM_KUNENA_REPORT_FLOOD', array_column($this->messages, 0));
    }

    /**
     * A report which nobody gets keeps its text too, and the next try does not wait for the flood protection.
     */
    public function testAReportWhichIsNotSentKeepsItsText(): void
    {
        $this->setting(['reportMsg' => 1, 'userReport' => 1, 'floodProtection' => 30, 'reportMail' => 0]);
        $this->insertRow('#__kunena_messages', ['id' => self::TOPIC, 'thread' => self::TOPIC, 'catid' => self::CATEGORY, 'userid' => self::OTHER, 'name' => 'x', 'subject' => 'Topic 1', 'hold' => 0, 'time' => 1000]);
        $this->insertRow('#__kunena_messages_text', ['mesid' => self::TOPIC, 'message' => 'Text']);
        $this->replace(KunenaTemplate::class, '_instances', ['agora' => $this->createStub(KunenaTemplate::class)]);

        $stored = [];
        $cache  = $this->createStub(OutputController::class);
        $cache->method('get')->willReturn(false);
        $cache->method('store')->willReturnCallback(static function ($data, $key) use (&$stored): bool {
            $stored[$key] = $data;

            return true;
        });
        $cache->method('__call')->willReturnCallback(static function ($name, $arguments) use (&$stored): bool {
            if ($name === 'remove') {
                unset($stored[$arguments[0]]);
            }

            return true;
        });
        $factory = $this->createStub(CacheControllerFactoryInterface::class);
        $factory->method('createCacheController')->willReturn($cache);
        Factory::getContainer()->set(CacheControllerFactoryInterface::class, $factory);

        $this->runTask('report', self::READER, ['id' => self::TOPIC, 'mesid' => self::TOPIC, 'catid' => self::CATEGORY, 'reason' => 'Spam', 'text' => 'Look'], 'post', 'site');

        $this->assertOnlyMessage('COM_KUNENA_REPORT_NOT_SEND', 'warning');
        $this->assertSame('Look', $this->userState['com_kunena.reportfields']['text'] ?? null);
        $this->assertStringContainsString('layout=report', (string) $this->redirect);
        $this->assertSame([], $stored);
    }

    /**
     * The moderators have the report in their inbox and want the e-mails too, which the forum does not send for reports: the reporter
     * was told that the address of the forum is wrong. Without an inbox nobody gets it, and he is told so.
     */
    public function testAReportInTheInboxOfTheModeratorsIsSent(): void
    {
        $this->setting(['reportMsg' => 1, 'userReport' => 1, 'floodProtection' => 0, 'reportMail' => 0, 'sendEmails' => 1, 'logModeration' => 0]);
        $this->insertRow('#__kunena_messages', ['id' => self::TOPIC, 'thread' => self::TOPIC, 'catid' => self::CATEGORY, 'userid' => self::OTHER, 'name' => 'x', 'subject' => 'Topic 1', 'hold' => 0, 'time' => 1000]);
        $this->insertRow('#__kunena_messages_text', ['mesid' => self::TOPIC, 'message' => 'Text']);
        $this->insertRow('#__kunena_user_categories', ['user_id' => self::OTHER, 'category_id' => self::CATEGORY, 'role' => 1]);
        $this->replace(KunenaTemplate::class, '_instances', ['agora' => $this->createStub(KunenaTemplate::class)]);

        foreach ([[true, 'COM_KUNENA_REPORT_SUCCESS', 'success'], [false, 'COM_KUNENA_REPORT_NOT_SEND', 'warning']] as [$inbox, $key, $type]) {
            $this->replace(KunenaPrivate::class, 'instance', new class ($inbox) extends KunenaPrivate {
                public function __construct(private readonly bool $inbox)
                {
                }

                public function keepsNotifications(): bool
                {
                    return $this->inbox;
                }
            });
            $this->runTask('report', self::READER, ['id' => self::TOPIC, 'mesid' => self::TOPIC, 'catid' => self::CATEGORY, 'reason' => 'Spam', 'text' => 'Look'], 'post', 'site');
            $this->assertOnlyMessage($key, $type);
        }
    }

    /**
     * A page which was opened before the topic was moved (with a link in the old category, which has the old id): the user read "unsubscribed",
     * but the subscription of the topic stayed, and a new one was stored for the link.
     */
    public function testTheSubscriptionOfAMovedTopicIsTheOneOfTheTopic(): void
    {
        $this->insertRow('#__kunena_topics', ['id' => 9, 'category_id' => self::CATEGORY, 'subject' => 'Topic 1', 'hold' => 0, 'moved_id' => self::TOPIC, 'language' => '*',
            'first_post_id' => self::TOPIC, 'first_post_time' => 1000, 'first_post_userid' => self::OTHER]);

        $this->runTask('unsubscribe', self::READER, ['id' => 9], 'get', 'site');

        $this->assertNotContains(self::TOPIC, $this->subscribed(self::READER));
        $this->assertContains(self::TOPIC, $this->subscribed(self::OTHER));
    }

    /**
     * The same button in two tabs: the second click took the bookmark and the reaction away again. A link without the state (an older layout of
     * a site) still changes it.
     */
    public function testABookmarkAndAReactionOfTwoTabsStay(): void
    {
        $this->setting(['bookmarks' => 1, 'reactions' => 'A B']);
        $this->getDBDriver()->setQuery('DELETE FROM #__kunena_bookmarks')->execute();
        $this->getDBDriver()->setQuery('DELETE FROM #__kunena_reactions')->execute();
        $this->insertRow('#__kunena_messages', ['id' => 1, 'parent' => 0, 'thread' => self::TOPIC, 'catid' => self::CATEGORY, 'userid' => self::OTHER, 'name' => 'Other', 'subject' => 'Topic', 'time' => 1000, 'ip' => '']);
        $this->insertRow('#__kunena_messages_text', ['mesid' => 1, 'message' => 'Text']);

        foreach (['bookmark' => ['mesid' => 1], 'react' => ['mesid' => 1, 'reaction' => 'A']] as $task => $request) {
            $table = '#__kunena_' . ($task === 'react' ? 'reactions' : 'bookmarks');

            foreach ([[1, 1], [1, 1], [0, 0], [0, 0], [null, 1], [null, 0]] as $step => [$wanted, $rows]) {
                $this->runTask($task, self::READER, $request + ($wanted === null ? [] : ['on' => $wanted]), 'get', 'site');
                $this->assertSame(['success'], array_column($this->messages, 1), "$task, step $step");
                $this->assertCount($rows, $this->fetchAll("SELECT * FROM $table WHERE user_id = " . self::READER), "$task, step $step");
            }
        }
    }
}
