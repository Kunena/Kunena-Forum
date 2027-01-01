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

use Kunena\Forum\Libraries\Log\KunenaLog;
use Kunena\Forum\Site\Controllers\TopicsController;
use Kunena\Tests\Integration\Component\ControllerTestCase;
use ReflectionProperty;

/**
 * "Move selected" of the lists of posts.
 */
final class TopicsControllerMovePostsTest extends ControllerTestCase
{
    private const int MODERATOR = 11;

    private const int AUTHOR = 20;

    protected array $settings = ['logModeration' => 1];

    protected function controller(): string
    {
        return TopicsController::class;
    }

    protected function setUp(): void
    {
        parent::setUp();

        // The entries are written at the end of the request: the test reads them before.
        $this->replace(KunenaLog::class, 'entries', []);
        $this->replace(KunenaLog::class, 'flushRegistered', true);
        $this->user(self::MODERATOR);
        $this->user(self::AUTHOR);

        foreach ([self::CATEGORY, self::OTHER_CATEGORY] as $category) {
            $this->insertRow('#__kunena_user_categories', ['user_id' => self::MODERATOR, 'category_id' => $category, 'role' => 1, 'params' => '']);
        }

        $this->getDBDriver()->setQuery('UPDATE #__kunena_categories SET numTopics = 2, numPosts = 5 WHERE id = ' . self::CATEGORY)->execute();
        $this->topic(1, [1, 2, 3]);
        $this->topic(2, [4, 5]);
    }

    /**
     * @param   int[]  $posts
     */
    private function topic(int $id, array $posts): void
    {
        $this->insertRow('#__kunena_topics', [
            'id'            => $id, 'category_id' => self::CATEGORY, 'subject' => "Topic $id", 'hold' => 0, 'posts' => \count($posts), 'language' => '*',
            'first_post_id' => reset($posts), 'first_post_time' => 1000 + reset($posts), 'first_post_userid' => self::AUTHOR,
            'last_post_id'  => end($posts), 'last_post_time' => 1000 + end($posts), 'last_post_userid' => self::AUTHOR,
        ]);

        foreach ($posts as $post) {
            $this->insertRow('#__kunena_messages', [
                'id'      => $post, 'parent' => 0, 'thread' => $id, 'catid' => self::CATEGORY, 'userid' => self::AUTHOR, 'name' => 'Author',
                'subject' => "Topic $id", 'time' => 1000 + $post, 'hold' => 0, 'ip' => '', 'notified' => 1,
            ]);
            $this->insertRow('#__kunena_messages_text', ['mesid' => $post, 'message' => "Message $post"]);
        }
    }

    /**
     * Each of the ticked posts became a topic of its own: a conversation which was moved was torn apart.
     */
    public function testThePostsOfOneTopicStayTogether(): void
    {
        $this->runTask('move', self::MODERATOR, ['posts' => [2 => '1', 3 => '1', 4 => '1', 5 => '1'], 'target' => self::OTHER_CATEGORY], 'post', 'site');

        $this->assertOnlyMessage('COM_KUNENA_ACTION_POST_SUCCESS_MOVE', 'success');
        $threads = $this->column('#__kunena_messages', 'thread');

        // The rest of topic 1 stays, its two posts share a new topic, and topic 2 moves as a whole.
        $this->assertSame(1, $threads[1]);
        $this->assertSame($threads[2], $threads[3]);
        $this->assertNotSame(1, $threads[2]);
        $this->assertSame([2, 2], [$threads[4], $threads[5]]);
        $this->assertSame([1 => self::CATEGORY, 2 => self::OTHER_CATEGORY, $threads[2] => self::OTHER_CATEGORY], $this->column('#__kunena_topics', 'category_id'));
        $this->assertSame([1 => 1, 2 => 2, $threads[2] => 2], $this->column('#__kunena_topics', 'posts'));

        // Every post has its entry in the moderation log, under the category which it left.
        $entries = (new ReflectionProperty(KunenaLog::class, 'entries'))->getValue();
        $this->assertSame(array_fill(0, 4, KunenaLog::LOG_POST_MODERATE), array_map(static fn ($entry) => $entry->getData()['operation'], $entries));
        $this->assertSame(array_fill(0, 4, self::CATEGORY), array_map(static fn ($entry): int => (int) $entry->getData()['category_id'], $entries));
    }
    /**
     * The ticked link of a topic which was moved: the link was moved, and the page told that the topic was.
     */
    public function testTheLinkOfAMovedTopicStays(): void
    {
        $this->insertRow('#__kunena_topics', ['id' => 9, 'category_id' => self::CATEGORY, 'subject' => 'Topic 1', 'hold' => 0, 'moved_id' => 1, 'language' => '*']);

        $this->runTask('move', self::MODERATOR, ['topics' => [9 => '1'], 'target' => self::OTHER_CATEGORY], 'post', 'site');

        $this->assertOnlyMessage('COM_KUNENA_MODERATION_NOTHING_CHANGED', 'notice');
        $this->assertSame([1 => self::CATEGORY, 2 => self::CATEGORY, 9 => self::CATEGORY], $this->column('#__kunena_topics', 'category_id'));
    }

    /**
     * "Delete selected" on posts which were deleted with their topic: they became posts which were deleted by themselves, and stayed deleted when
     * the topic was restored.
     */
    public function testAPostWhichIsDeletedAlreadyKeepsItsState(): void
    {
        $this->setting(['modSeeDeleted' => 1]);
        $this->getDBDriver()->setQuery('UPDATE #__kunena_messages SET hold = 3 WHERE thread = 1')->execute();
        $this->getDBDriver()->setQuery('UPDATE #__kunena_topics SET hold = 3 WHERE id = 1')->execute();

        $this->runTask('delete_posts', self::MODERATOR, ['posts' => [2 => '1', 3 => '1']], 'post', 'site');

        $this->assertOnlyMessage('COM_KUNENA_MODERATION_NOTHING_CHANGED', 'notice');
        $this->assertSame([1 => 3, 2 => 3, 3 => 3, 4 => 0, 5 => 0], $this->column('#__kunena_messages', 'hold'));
    }
}
