<?php

declare(strict_types=1);

namespace Kunena\Tests\Integration\Component\Site\Controllers;

use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Template\KunenaTemplate;
use Kunena\Forum\Site\Controllers\TopicController;
use Kunena\Tests\Integration\Component\ControllerTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * "Category Subscriptions: only new topics" with "Topic Subscriptions: every reply": the e-mail of a new topic does not end the
 * subscription of who subscribes to that topic already (a moderator who read it while it waited for approval).
 */
final class ApprovedTopicKeepsSubscriptionTest extends ControllerTestCase
{
    protected function controller(): string
    {
        return TopicController::class;
    }

    public static function modes(): array
    {
        return ['new topics and replies' => ['post'], 'new topics only' => ['topic']];
    }

    #[DataProvider('modes')]
    public function testTheModeratorGetsTheReplies(string $categorySubscriptions): void
    {
        \defined('KPATH_FRAMEWORK') || \define('KPATH_FRAMEWORK', \dirname(__DIR__, 5) . '/src/libraries/kunena');
        $template         = $this->createStub(KunenaTemplate::class);
        $template->params = new Registry();
        $this->replace(KunenaTemplate::class, '_instances', ['agora' => $template]);
        $this->siteConfig = ['mailonline' => 1, 'secret' => 's'];
        $this->setting(['categorySubscriptions' => $categorySubscriptions, 'topicSubscriptions' => 'every', 'mailModerators' => -1, 'mailAdministrators' => -1, 'sendEmails' => 1,
            'email' => 'forum@example.com', 'logModeration' => 0, 'floodProtection' => 0]);

        foreach ([20, 21, 22] as $id) {
            $this->user($id, $id === 22 ? [] : ['moderator' => 1]);
        }

        $this->insertRow('#__kunena_user_categories', ['user_id' => 20, 'category_id' => self::CATEGORY, 'role' => 1]);
        // The other moderator subscribes to the category and to the waiting topic.
        $this->insertRow('#__kunena_user_categories', ['user_id' => 21, 'category_id' => self::CATEGORY, 'role' => 1, 'subscribed' => 1]);
        $this->insertRow('#__kunena_user_topics', ['user_id' => 21, 'topic_id' => 1, 'category_id' => self::CATEGORY, 'subscribed' => 1]);
        $time = time() - 600;
        $this->insertRow('#__kunena_topics', ['id' => 1, 'category_id' => self::CATEGORY, 'subject' => 'T', 'posts' => 0, 'hold' => 1, 'first_post_id' => 1, 'first_post_time' => $time, 'first_post_userid' => 22, 'first_post_message' => 'Text', 'last_post_id' => 1, 'last_post_time' => $time, 'last_post_userid' => 22, 'params' => '', 'language' => '*']);
        $this->insertRow('#__kunena_messages', ['id' => 1, 'parent' => 0, 'thread' => 1, 'catid' => self::CATEGORY, 'name' => 'user22', 'userid' => 22, 'subject' => 'T', 'time' => $time, 'hold' => 1]);
        $this->insertRow('#__kunena_messages_text', ['mesid' => 1, 'message' => 'Text']);

        $this->runTask('approve', 20, ['catid' => self::CATEGORY, 'id' => 1, 'mesid' => 1], 'get', 'site');
        $this->assertSame([1 => 0], $this->column('#__kunena_messages', 'hold'), json_encode($this->messages));
        $this->assertContains(21, $this->receivers(1), 'The new topic.');

        $this->runTask('post', 22, ['catid' => self::CATEGORY, 'id' => 1, 'parentid' => 1, 'subject' => 'T', 'message' => 'A reply'], 'post', 'site');
        $ids = array_keys($this->column('#__kunena_messages', 'hold'));
        $this->assertCount(2, $ids, json_encode($this->messages));
        $this->assertContains(21, $this->receivers($ids[1]), 'The reply.');
    }

    private function receivers(int $id): array
    {
        $ids = [];

        foreach ($this->fetchAll('SELECT emailListJson FROM #__kunena_notifications_mailsqueue WHERE messageId = ' . $id) as $row) {
            array_push($ids, ...array_map(static fn ($to): int => (int) $to->id, json_decode($row['emailListJson'])));
        }

        return $ids;
    }
}
