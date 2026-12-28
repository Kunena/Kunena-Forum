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

use Kunena\Forum\Libraries\Template\KunenaTemplate;
use Kunena\Forum\Site\Controllers\TopicsController;
use Kunena\Tests\Integration\Component\ControllerTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * An action on a list of topics which changes nothing, as another moderator (or the user himself in another tab) was first, says so: the page came
 * back without a word, or with "NOT removed from your favorites" as a success.
 */
class TopicsControllerNothingChangedTest extends ControllerTestCase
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
            'restore'    => ['restore', 'COM_KUNENA_MODERATION_NOTHING_CHANGED'],
            'status'     => ['status', 'COM_KUNENA_MODERATION_NOTHING_CHANGED'],
            'unfavorite' => ['unfavorite', 'COM_KUNENA_POST_NO_UNFAVORITED_TOPIC'],
        ];
    }

    #[DataProvider('actions')]
    public function testItIsSaid(string $task, string $message): void
    {
        $this->user(10);
        $this->insertRow('#__kunena_user_categories', ['user_id' => 10, 'category_id' => self::CATEGORY, 'role' => 1, 'params' => '']);
        $this->insertRow('#__kunena_messages', ['id' => 1, 'parent' => 0, 'thread' => 1, 'catid' => self::CATEGORY, 'userid' => 10, 'name' => 'Name', 'subject' => 'Topic', 'time' => 1000, 'hold' => 0, 'ip' => '', 'notified' => 1]);
        $this->insertRow('#__kunena_messages_text', ['mesid' => 1, 'message' => 'Message']);
        $this->insertRow('#__kunena_topics', [
            'id'            => 1, 'category_id' => self::CATEGORY, 'subject' => 'Topic', 'hold' => 0, 'posts' => 1, 'language' => '*',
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
}
