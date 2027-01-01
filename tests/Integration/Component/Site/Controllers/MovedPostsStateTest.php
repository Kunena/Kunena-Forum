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

use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopic;
use Kunena\Forum\Libraries\Log\KunenaLog;
use Kunena\Forum\Libraries\Template\KunenaTemplate;
use Kunena\Forum\Site\Controllers\TopicController;
use Kunena\Tests\Integration\Component\ControllerTestCase;

/**
 * What a moderator deleted, or what waits for its date, stays so after a merge, a delete and a restore of the topic.
 */
final class MovedPostsStateTest extends ControllerTestCase
{
    private const int MODERATOR = 10;

    private const int AUTHOR = 20;

    protected array $settings = ['logModeration' => 1];

    protected function controller(): string
    {
        return TopicController::class;
    }

    protected function setUp(): void
    {
        parent::setUp();

        $template         = $this->createStub(KunenaTemplate::class);
        $template->params = new Registry(['disableEmoticons' => '1']);
        $template->method('getUserTopicIcons')->willReturn([KunenaTopic::ICON_SOLVED => (object) ['id' => KunenaTopic::ICON_SOLVED]]);
        $this->replace(KunenaTemplate::class, '_instances', ['agora' => $template]);
        $this->replace(KunenaLog::class, 'entries', []);
        $this->replace(KunenaLog::class, 'flushRegistered', true);
        $this->user(self::MODERATOR);
        $this->user(self::AUTHOR);
        $this->insertRow('#__kunena_user_categories', ['user_id' => self::MODERATOR, 'category_id' => 0, 'role' => 2, 'params' => '']);
        $this->superUsers = [self::MODERATOR];
    }

    /**
     * @param   array<int, array<string, int>>  $messages  The columns of each message by its id.
     */
    private function topic(int $id, int $hold, array $messages, array $topic = []): void
    {
        $ids   = array_keys($messages);
        $shown = array_keys(array_filter($messages, static fn (array $row): bool => ($row['hold'] ?? 0) === $hold));
        $this->insertRow('#__kunena_topics', $topic + [
            'id'            => $id, 'category_id' => self::CATEGORY, 'subject' => "Topic $id", 'hold' => $hold, 'posts' => \count($shown), 'language' => '*',
            'first_post_id' => min($shown), 'first_post_time' => 1000 + min($shown), 'first_post_userid' => self::AUTHOR,
            'last_post_id'  => max($shown), 'last_post_time' => 1000 + max($shown), 'last_post_userid' => self::AUTHOR,
        ]);

        foreach ($messages as $message => $row) {
            $this->insertRow('#__kunena_messages', $row + [
                'id'      => $message, 'parent' => $message === min($ids) ? 0 : min($ids), 'thread' => $id, 'catid' => self::CATEGORY, 'userid' => self::AUTHOR,
                'subject' => "Topic $id", 'name' => 'Author', 'time' => 1000 + $message, 'hold' => 0, 'ip' => '', 'notified' => 1,
            ]);
            $this->insertRow('#__kunena_messages_text', ['mesid' => $message, 'message' => "Message $message"]);
        }
    }

    /**
     * @param   array<string, int|string>  $request
     */
    private function click(string $task, array $request): void
    {
        $this->runTask($task, self::MODERATOR, $request, $task === 'move' ? 'post' : 'get', 'site');
    }

    public function testThePostsOfADeletedTopicStayDeletedInTheTopicItWasMergedInto(): void
    {
        $this->topic(1, 0, [1 => [], 2 => []]);
        $this->topic(2, 0, [3 => []]);

        $this->click('delete', ['id' => 1]);
        $this->click('move', ['id' => 1, 'targettopic' => 2]);
        $this->assertSame([3], array_keys($this->column('#__kunena_messages', 'hold', 'hold = 0')), 'after the merge');

        $this->click('delete', ['id' => 2]);
        $this->click('undelete', ['id' => 2]);
        $this->assertSame([3], array_keys($this->column('#__kunena_messages', 'hold', 'hold = 0')), 'after the restore of the target');
    }
    public function testAScheduledReplyStillWaitsForItsDateAfterTheRestoreOfItsWaitingTopic(): void
    {
        $this->topic(1, 1, [1 => ['hold' => 1], 2 => ['hold' => 1, 'scheduled_time' => 4000000000, 'notified' => 0]]);

        $this->click('delete', ['id' => 1]);
        $this->click('undelete', ['id' => 1]);

        $this->assertSame([2 => 1], $this->column('#__kunena_messages', 'hold', 'id = 2'));
    }
    public function testTheAcceptedAnswerGoesWithItsQuestionIntoAnotherTopic(): void
    {
        $this->topic(1, 0, [2 => [], 3 => [], 4 => []], ['answer_id' => 4, 'icon_id' => KunenaTopic::ICON_SOLVED]);
        $this->insertRow('#__kunena_messages', ['id' => 1, 'parent' => 0, 'thread' => 1, 'catid' => self::CATEGORY, 'userid' => self::AUTHOR, 'subject' => 'x', 'name' => 'Author', 'time' => 900, 'hold' => 2, 'ip' => '', 'notified' => 1]);
        $this->insertRow('#__kunena_messages_text', ['mesid' => 1, 'message' => 'Deleted']);
        $this->topic(2, 0, [5 => []]);

        // "This post and the newer ones" from the first shown post: only a deleted post stays behind.
        $this->click('move', ['mesid' => 2, 'mode' => 'newer', 'targettopic' => 2]);

        $this->assertSame([1 => 1, 2 => 2, 3 => 2, 4 => 2, 5 => 2], $this->column('#__kunena_messages', 'thread'));
        $this->assertSame([2 => 4], $this->column('#__kunena_topics', 'answer_id', 'id = 2'));
    }
    public function testTheFilesOfADeletedPostOfAWaitingTopicAreNotCounted(): void
    {
        $this->topic(1, 1, [1 => ['hold' => 1], 2 => ['hold' => 1]], ['attachments' => 1]);
        $this->insertRow('#__kunena_attachments', ['mesid' => 2, 'userid' => self::AUTHOR, 'folder' => 'f', 'filetype' => 'text/plain', 'filename' => 'a.txt']);

        $this->click('delete', ['mesid' => 2]);

        $this->assertSame([1 => 0], $this->column('#__kunena_topics', 'attachments'));
    }
}
