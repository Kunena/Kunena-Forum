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

namespace Kunena\Tests\Integration\Component\Administrator\Controller;

use Joomla\CMS\Factory;
use Joomla\Registry\Registry;
use Kunena\Forum\Administrator\Controller\ToolsController;
use Kunena\Forum\Libraries\Log\KunenaLog;
use Kunena\Forum\Libraries\Template\KunenaTemplate;
use Kunena\Forum\Libraries\Tools\KunenaTopicManager;
use Kunena\Forum\Site\Controllers\TopicController;
use Kunena\Tests\Integration\Component\ControllerTestCase;
use ReflectionProperty;

/**
 * A message or a topic which is approved in the backend (the tool "Moderation queue", the list of the topics) is told to the
 * subscribers, as after an approval on the site.
 */
final class ApproveNotifiesTest extends ControllerTestCase
{
    private const int ADMIN = 10;

    private const int AUTHOR = 20;

    private const int SUBSCRIBER = 30;

    protected array $settings = ['email' => 'forum@example.org', 'sendEmails' => 1, 'allowSubscriptions' => 1, 'mailSubscribers' => 1, 'digestEmails' => 0, 'logModeration' => 1];

    protected array $siteConfig = ['mailonline' => 1];

    protected array $superUsers = [self::ADMIN];

    private string $controller = ToolsController::class;

    protected function controller(): string
    {
        return $this->controller;
    }

    protected function setUp(): void
    {
        parent::setUp();

        \defined('KPATH_ADMIN') || \define('KPATH_ADMIN', \dirname(__DIR__, 5) . '/src/admin');

        Factory::$language->method('getPluralSuffixes')->willReturn(['1']);
        $template         = $this->createStub(KunenaTemplate::class);
        $template->params = new Registry();
        $this->replace(KunenaTemplate::class, '_instances', ['agora' => $template]);

        // The entries are written at the end of the request: the test reads them before.
        $this->replace(KunenaLog::class, 'entries', []);
        $this->replace(KunenaLog::class, 'flushRegistered', true);
        array_map($this->user(...), [self::ADMIN, self::AUTHOR, self::SUBSCRIBER]);
        $this->insertRow('#__kunena_user_categories', ['user_id' => self::SUBSCRIBER, 'category_id' => self::CATEGORY, 'role' => 0, 'subscribed' => 1, 'params' => '']);

        foreach ([1 => 1000, 2 => 2000] as $id => $time) {
            $this->insertRow('#__kunena_messages', ['id' => $id, 'parent' => $id - 1, 'thread' => 1, 'catid' => self::CATEGORY, 'userid' => self::AUTHOR, 'name' => 'Author', 'subject' => 'Topic', 'time' => $time, 'hold' => 1, 'ip' => '', 'notified' => 0]);
            $this->insertRow('#__kunena_messages_text', ['mesid' => $id, 'message' => 'Message']);
        }
    }

    private function topic(int $hold): void
    {
        $this->insertRow('#__kunena_topics', [
            'id'            => 1, 'category_id' => self::CATEGORY, 'subject' => 'Topic', 'hold' => $hold, 'posts' => 1, 'language' => '*',
            'first_post_id' => 1, 'first_post_time' => 1000, 'first_post_userid' => self::AUTHOR,
            'last_post_id'  => 1, 'last_post_time' => 1000, 'last_post_userid' => self::AUTHOR,
        ]);
    }

    private function assertTold(int ...$messages): void
    {
        $mails = $this->fetchAll('SELECT messageId, url, emailListJson FROM #__kunena_notifications_mailsqueue ORDER BY id');
        $this->assertSame($messages, array_map(intval(...), array_column($mails, 'messageId')));

        foreach ($messages as $i => $message) {
            $this->assertSame(1, (int) $this->column('#__kunena_messages', 'notified')[$message]);
            $this->assertStringContainsString('user' . self::SUBSCRIBER . '@example.org', $mails[$i]['emailListJson']);
            $this->assertStringNotContainsString('administrator', $mails[$i]['url']);
        }
    }

    public function testAMessageOfTheModerationQueue(): void
    {
        $this->topic(0);
        $this->getDBDriver()->setQuery('UPDATE #__kunena_messages SET hold = 0 WHERE id = 1')->execute();

        $this->runTask('moderateQueue', self::ADMIN, ['queue_action' => 'approve', 'ids' => [2]], 'post', 'administrator');

        $this->assertSame([1 => 0, 2 => 0], array_map(intval(...), $this->column('#__kunena_messages', 'hold')), json_encode($this->messages));
        $this->assertTold(2);
    }

    public function testATopicOfTheListOfTheTopics(): void
    {
        $this->topic(1);
        // The application and the administrator of a task.
        $this->runTask('moderateQueue', self::ADMIN, ['ids' => []], 'post', 'administrator');

        $this->assertSame(['done' => 1, 'failed' => 0], KunenaTopicManager::apply([1], 'approve'));
        // The reply which waited too, after the first message: it was published in silence.
        $this->assertTold(1, 2);
    }
    /**
     * The activity of the moderators counts the entries of the log: who worked in the queue had done nothing.
     */
    public function testTheModerationQueueIsInTheLog(): void
    {
        $this->topic(0);
        $this->getDBDriver()->setQuery('UPDATE #__kunena_messages SET hold = 0 WHERE id = 1')->execute();

        $this->runTask('moderateQueue', self::ADMIN, ['queue_action' => 'approve', 'ids' => [2]], 'post', 'administrator');
        $this->runTask('moderateQueue', self::ADMIN, ['queue_action' => 'trash', 'ids' => [2]], 'post', 'administrator');

        $entries = array_map(static fn ($entry): array => $entry->getData(), (new ReflectionProperty(KunenaLog::class, 'entries'))->getValue());
        $entries = array_values(array_filter($entries, static fn (array $entry): bool => $entry['type'] === KunenaLog::TYPE_MODERATION));

        $this->assertSame([KunenaLog::LOG_POST_APPROVE, KunenaLog::LOG_POST_DELETE], array_column($entries, 'operation'), json_encode($this->messages));
        $this->assertSame([self::ADMIN, self::ADMIN], array_map(intval(...), array_column($entries, 'user_id')));
    }
    /**
     * The first post is a scheduled reply and the second one waits: the subscribers are told once about the one which is published.
     */
    public function testATopicOfTheSiteWhoseFirstPostIsScheduled(): void
    {
        $this->controller = TopicController::class;
        $this->insertRow('#__kunena_user_categories', ['user_id' => self::ADMIN, 'category_id' => 0, 'role' => 2, 'params' => '']);
        $this->topic(1);
        $this->getDBDriver()->setQuery('UPDATE #__kunena_messages SET scheduled_time = ' . (time() + 86400) . ' WHERE id = 1')->execute();

        $this->runTask('approve', self::ADMIN, ['id' => 1, 'catid' => self::CATEGORY], 'get', 'site');

        $this->assertSame([1 => 1, 2 => 0], array_map(intval(...), $this->column('#__kunena_messages', 'hold')), json_encode($this->messages));
        $this->assertTold(2);
    }
    public function testATopicOfTheListWithOnlyAScheduledReplyStays(): void
    {
        $this->topic(1);
        $this->getDBDriver()->setQuery('DELETE FROM #__kunena_messages WHERE id = 2')->execute();
        $this->getDBDriver()->setQuery('UPDATE #__kunena_messages SET scheduled_time = ' . (time() + 86400) . ' WHERE id = 1')->execute();
        // The application and the administrator of a task.
        $this->runTask('moderateQueue', self::ADMIN, ['ids' => []], 'post', 'administrator');

        $this->assertSame(1, KunenaTopicManager::apply([1], 'approve')['failed']);
        $this->assertSame([1 => 1], array_map(intval(...), $this->column('#__kunena_topics', 'hold')));
    }
}
