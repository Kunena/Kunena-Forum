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

use Kunena\Forum\Libraries\Forum\Message\Thankyou\KunenaMessageThankyouHelper;
use Kunena\Forum\Libraries\Integration\KunenaActivity;
use Kunena\Forum\Libraries\Log\KunenaLog;
use Kunena\Forum\Libraries\Template\KunenaTemplate;
use Kunena\Forum\Site\Controllers\TopicController;
use Kunena\Tests\Integration\Component\ControllerTestCase;
use ReflectionProperty;

/**
 * A thank you which is taken back: by the member himself it is his own action, by a moderator it is moderation.
 */
final class TopicControllerUnthankyouLogTest extends ControllerTestCase
{
    private const int MODERATOR = 11;

    private const int AUTHOR = 42;

    private const int MEMBER = 43;

    protected array $settings = ['logModeration' => 1, 'showThankYou' => 1];

    protected function controller(): string
    {
        return TopicController::class;
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->replace(KunenaTemplate::class, '_instances', ['agora' => $this->createStub(KunenaTemplate::class)]);
        $this->replace(KunenaMessageThankyouHelper::class, '_instances', []);
        // The entries are written at the end of the request: the test reads them before.
        $this->replace(KunenaLog::class, 'entries', []);
        $this->replace(KunenaLog::class, 'flushRegistered', true);

        foreach ([self::MODERATOR, self::AUTHOR, self::MEMBER] as $id) {
            $this->user($id);
        }

        $this->insertRow('#__kunena_user_categories', ['user_id' => self::MODERATOR, 'category_id' => self::CATEGORY, 'role' => 1, 'params' => '']);
        $this->insertRow('#__kunena_topics', [
            'id'            => 1, 'category_id' => self::CATEGORY, 'subject' => 'Topic', 'hold' => 0, 'posts' => 1, 'language' => '*',
            'first_post_id' => 1, 'first_post_time' => 1000, 'first_post_userid' => self::AUTHOR,
            'last_post_id'  => 1, 'last_post_time' => 1000, 'last_post_userid' => self::AUTHOR,
        ]);
        $this->insertRow('#__kunena_messages', [
            'id'   => 1, 'parent' => 0, 'thread' => 1, 'catid' => self::CATEGORY, 'userid' => self::AUTHOR, 'name' => 'Author', 'subject' => 'Topic',
            'time' => 1000, 'hold' => 0, 'ip' => '', 'notified' => 1,
        ]);
        $this->insertRow('#__kunena_messages_text', ['mesid' => 1, 'message' => 'Message']);
        $this->insertRow('#__kunena_thankyou', ['postid' => 1, 'userid' => self::MEMBER, 'targetuserid' => self::AUTHOR, 'time' => '2026-01-01 00:00:00']);
    }

    private function entries(int $userid, array $request): array
    {
        $this->runTask('unthankyou', $userid, $request + ['task' => 'unthankyou', 'mesid' => 1], 'get', 'site');
        $this->assertOnlyMessage('COM_KUNENA_THANKYOU_REMOVED_SUCCESS', 'success');

        return array_map(static fn ($entry): array => [$entry->getData()['operation'], (int) $entry->getData()['type']], (new ReflectionProperty(KunenaLog::class, 'entries'))->getValue());
    }

    public function testAMemberWhoTakesHisOwnThankYouBackIsNoModerator(): void
    {
        $this->assertSame([[KunenaLog::LOG_POST_UNTHANKYOU, KunenaLog::TYPE_ACTION]], $this->entries(self::MEMBER, []));
    }

    /**
     * A plugin which takes the points of the thank you back takes them from the user who gave it.
     */
    public function testTheIntegrationsGetTheUserWhoseThankYouItWas(): void
    {
        $activity = new class () extends KunenaActivity {
            public array $users = [];

            public function __construct()
            {
            }

            public function __call(string $method, array $arguments)
            {
                $method === 'onAfterUnThankyou' && $this->users = [(int) $arguments[0], (int) $arguments[1]];

                return null;
            }
        };
        $this->replace(KunenaActivity::class, 'instance', $activity);
        $this->entries(self::MODERATOR, ['userid' => self::MEMBER]);

        $this->assertSame([self::MEMBER, self::AUTHOR], $activity->users);
    }

    public function testTheThankYouOfSomeoneElseIsTakenAwayByAModerator(): void
    {
        $this->assertSame([[KunenaLog::LOG_POST_UNTHANKYOU, KunenaLog::TYPE_MODERATION]], $this->entries(self::MODERATOR, ['userid' => self::MEMBER]));
    }
}
