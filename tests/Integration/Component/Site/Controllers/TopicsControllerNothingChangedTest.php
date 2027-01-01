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

use Kunena\Forum\Libraries\Template\KunenaTemplate;
use Kunena\Forum\Site\Controllers\TopicsController;
use Kunena\Tests\Integration\Component\ControllerTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * An action on a list of topics which changes nothing, as another moderator (or the user himself in another tab) was first, says so: the page came
 * back without a word, or with "NOT removed from your favorites" as a success.
 */
final class TopicsControllerNothingChangedTest extends ControllerTestCase
{
    protected array $settings = ['logModeration' => 0, 'allowFavorites' => 1];

    protected function controller(): string
    {
        return TopicsController::class;
    }

    public static function actions(): array
    {
        return [
            'approve'    => ['approve', 'COM_KUNENA_MODERATION_NOTHING_CHANGED'],
            // "Delete selected" in the list of deleted topics.
            'delete'     => ['delete', 'COM_KUNENA_MODERATION_NOTHING_CHANGED', 3],
            'restore'    => ['restore', 'COM_KUNENA_MODERATION_NOTHING_CHANGED'],
            'status'     => ['status', 'COM_KUNENA_MODERATION_NOTHING_CHANGED'],
            'unfavorite' => ['unfavorite', 'COM_KUNENA_POST_NO_UNFAVORITED_TOPIC'],
        ];
    }

    #[DataProvider('actions')]
    public function testItIsSaid(string $task, string $message, int $hold = 0): void
    {
        $this->user(10);
        $this->insertRow('#__kunena_user_categories', ['user_id' => 10, 'category_id' => self::CATEGORY, 'role' => 1, 'params' => '']);

        // Who sees the deleted topics.
        if ($hold) {
            $this->insertRow('#__kunena_user_categories', ['user_id' => 10, 'category_id' => 0, 'role' => 2, 'params' => '']);
        }

        $this->insertRow('#__kunena_messages', ['id' => 1, 'parent' => 0, 'thread' => 1, 'catid' => self::CATEGORY, 'userid' => 10, 'name' => 'Name', 'subject' => 'Topic', 'time' => 1000, 'hold' => $hold, 'ip' => '', 'notified' => 1]);
        $this->insertRow('#__kunena_messages_text', ['mesid' => 1, 'message' => 'Message']);
        $this->insertRow('#__kunena_topics', [
            'id'            => 1, 'category_id' => self::CATEGORY, 'subject' => 'Topic', 'hold' => $hold, 'posts' => 1, 'language' => '*',
            'first_post_id' => 1, 'first_post_time' => 1000, 'first_post_userid' => 10,
            'last_post_id'  => 1, 'last_post_time' => 1000, 'last_post_userid' => 10,
        ]);

        // The template "agora" with one status.
        $template = $this->createStub(KunenaTemplate::class);
        $template->method('getUserTopicIcons')->willReturn([0 => 'default']);
        $this->replace(KunenaTemplate::class, '_instances', ['agora' => $template]);

        $this->runTask($task, 10, ['topics' => [1 => '1'], 'status_icon' => 0], 'post', 'site');

        $this->assertOnlyMessage($message, 'notice');
    }

    /**
     * Another status for a solved topic takes the accepted answer away, as "Mark as not solved": the topic kept the box "Accepted answer".
     */
    public function testATopicWhichIsNotSolvedAnyMoreHasNoAcceptedAnswer(): void
    {
        $this->user(10);
        $this->insertRow('#__kunena_user_categories', ['user_id' => 10, 'category_id' => self::CATEGORY, 'role' => 1, 'params' => '']);

        foreach ([1, 2] as $id) {
            $this->insertRow('#__kunena_messages', ['id' => $id, 'parent' => $id - 1, 'thread' => 1, 'catid' => self::CATEGORY, 'userid' => 10, 'name' => 'Name', 'subject' => 'Topic', 'time' => 1000 + $id, 'hold' => 0, 'ip' => '', 'notified' => 1]);
            $this->insertRow('#__kunena_messages_text', ['mesid' => $id, 'message' => 'Message']);
        }

        $this->insertRow('#__kunena_topics', [
            'id'            => 1, 'category_id' => self::CATEGORY, 'subject' => 'Topic', 'hold' => 0, 'posts' => 2, 'language' => '*',
            'first_post_id' => 1, 'first_post_time' => 1001, 'first_post_userid' => 10,
            'last_post_id'  => 2, 'last_post_time' => 1002, 'last_post_userid' => 10,
            'icon_id'       => 8, 'answer_id' => 2,
        ]);

        $template = $this->createStub(KunenaTemplate::class);
        $template->method('getUserTopicIcons')->willReturn([0 => 'default', 8 => 'solved']);
        $this->replace(KunenaTemplate::class, '_instances', ['agora' => $template]);

        $this->runTask('status', 10, ['topics' => [1 => '1'], 'status_icon' => 0], 'post', 'site');

        $this->assertSame([0, 0], array_map(intval(...), array_values($this->fetchAll('SELECT icon_id, answer_id FROM #__kunena_topics WHERE id = 1')[0])));
    }
}
