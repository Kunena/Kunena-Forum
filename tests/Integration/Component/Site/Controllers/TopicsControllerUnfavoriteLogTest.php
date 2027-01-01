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
 * The favorites are private: a user who takes topics of others out of them is no moderator, and the moderation log (which the moderators
 * of the category read) does not name him.
 */
final class TopicsControllerUnfavoriteLogTest extends ControllerTestCase
{
    private const int AUTHOR = 42;

    private const int MEMBER = 43;

    protected array $settings = ['logModeration' => 1, 'allowFavorites' => 1];

    protected function controller(): string
    {
        return TopicsController::class;
    }

    public function testTheUnfavoriteOfATopicOfSomeoneElseIsNoModeration(): void
    {
        // The entries are written at the end of the request: the test reads them before.
        $this->replace(KunenaLog::class, 'entries', []);
        $this->replace(KunenaLog::class, 'flushRegistered', true);
        $this->user(self::AUTHOR);
        $this->user(self::MEMBER);
        $this->insertRow('#__kunena_topics', [
            'id'            => 1, 'category_id' => self::CATEGORY, 'subject' => 'Topic', 'hold' => 0, 'posts' => 1, 'language' => '*',
            'first_post_id' => 1, 'first_post_time' => 1000, 'first_post_userid' => self::AUTHOR,
            'last_post_id'  => 1, 'last_post_time' => 1000, 'last_post_userid' => self::AUTHOR,
        ]);
        $this->insertRow('#__kunena_user_topics', ['user_id' => self::MEMBER, 'topic_id' => 1, 'category_id' => self::CATEGORY, 'favorite' => 1]);

        $this->runTask('unfavorite', self::MEMBER, ['topics' => [1 => '1']], 'post', 'site');

        $this->assertOnlyMessage('COM_KUNENA_USER_UNFAVORITE_YES', 'success');
        $entries = (new ReflectionProperty(KunenaLog::class, 'entries'))->getValue();
        $this->assertCount(1, $entries);
        $this->assertSame([KunenaLog::LOG_TOPIC_UNFAVORITE, KunenaLog::TYPE_ACTION], [$entries[0]->getData()['operation'], (int) $entries[0]->getData()['type']]);
    }
}
