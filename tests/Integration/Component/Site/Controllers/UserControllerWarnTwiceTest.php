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
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Template\KunenaTemplate;
use Kunena\Forum\Site\Controllers\UserController;
use Kunena\Tests\Integration\Component\ControllerTestCase;

/**
 * A double click on the button of a warning: the warning counts once.
 */
final class UserControllerWarnTwiceTest extends ControllerTestCase
{
    private const int ADMIN = 10;

    private const int MEMBER = 20;

    protected array $settings = ['warnings' => 1, 'warningBanPoints' => 10, 'warningBanDays' => 7, 'warningExpireDays' => 30, 'logModeration' => 0];

    protected function controller(): string
    {
        return UserController::class;
    }

    protected function setUp(): void
    {
        parent::setUp();

        $template         = $this->createStub(KunenaTemplate::class);
        $template->params = new Registry();
        $this->replace(KunenaTemplate::class, '_instances', ['agora' => $template]);

        $this->user(self::ADMIN);
        $this->user(self::MEMBER);
        $this->insertRow('#__kunena_user_categories', ['user_id' => self::ADMIN, 'category_id' => 0, 'role' => 2, 'params' => '']);
    }

    public function testTheSecondClickIsTheSameWarning(): void
    {
        $this->insertRow('#__kunena_topics', ['id' => 1, 'category_id' => self::CATEGORY, 'subject' => 'T', 'posts' => 1, 'first_post_id' => 1, 'first_post_time' => 1000, 'first_post_userid' => self::MEMBER, 'last_post_id' => 1, 'last_post_time' => 1000, 'last_post_userid' => self::MEMBER, 'language' => '*']);
        $this->insertRow('#__kunena_messages', ['id' => 1, 'thread' => 1, 'catid' => self::CATEGORY, 'userid' => self::MEMBER, 'name' => 'N', 'subject' => 'T', 'time' => 1000, 'ip' => '']);
        $this->insertRow('#__kunena_messages_text', ['mesid' => 1, 'message' => 'Text']);

        Factory::$language->method('getPluralSuffixes')->willReturn(['1']);

        foreach ([['Rude', 1], ['Rude', 1], ['Spam', 2]] as [$reason, $warnings]) {
            $this->runTask('warn', self::ADMIN, ['mesid' => 1, 'id' => 1, 'points' => 5, 'reason' => $reason], 'post', 'site');
            $this->assertCount($warnings, $this->fetchAll('SELECT id FROM #__kunena_warnings'), json_encode($this->messages));
            $this->assertCount($warnings - 1, $this->fetchAll('SELECT id FROM #__kunena_users_banned'), 'Ten points ban the user.');
        }
    }
    /**
     * Who moderates one category warns there, and takes back the warnings of that category only: he could remove none.
     */
    public function testAModeratorOfOneCategoryTakesBackTheWarningsOfThatCategory(): void
    {
        $this->user(11);
        $this->insertRow('#__kunena_user_categories', ['user_id' => 11, 'category_id' => self::CATEGORY, 'role' => 1, 'params' => '']);

        foreach ([1 => self::CATEGORY, 2 => self::OTHER_CATEGORY] as $id => $category) {
            $this->insertRow('#__kunena_topics', ['id' => $id, 'category_id' => $category, 'subject' => 'T', 'posts' => 1, 'first_post_id' => $id, 'first_post_time' => 1000, 'first_post_userid' => self::MEMBER, 'last_post_id' => $id, 'last_post_time' => 1000, 'last_post_userid' => self::MEMBER, 'language' => '*']);
            $this->insertRow('#__kunena_messages', ['id' => $id, 'thread' => $id, 'catid' => $category, 'userid' => self::MEMBER, 'name' => 'N', 'subject' => 'T', 'time' => 1000, 'ip' => '']);
            $this->insertRow('#__kunena_messages_text', ['mesid' => $id, 'message' => 'Text']);
            $this->insertRow('#__kunena_warnings', ['id' => $id, 'user_id' => self::MEMBER, 'moderator_id' => 11, 'message_id' => $id, 'points' => 1, 'reason' => 'Rude', 'created_time' => 1000, 'expires_time' => 0]);
        }

        // A warning whose message is gone: for the moderators of the whole forum.
        $this->insertRow('#__kunena_warnings', ['id' => 3, 'user_id' => self::MEMBER, 'moderator_id' => 11, 'message_id' => 99, 'points' => 1, 'reason' => 'Rude', 'created_time' => 1000, 'expires_time' => 0]);

        foreach ([1, 2, 3] as $id) {
            $this->runTask('unwarn', 11, ['id' => $id], 'post', 'site');
        }

        $this->assertEquals([['id' => 2], ['id' => 3]], $this->fetchAll('SELECT id FROM #__kunena_warnings ORDER BY id'));
    }

    /**
     * A second click on "Remove" said "no access", although the warning was removed.
     */
    public function testRemovingAWarningWhichIsGoneIsNoError(): void
    {
        $this->insertRow('#__kunena_warnings', ['id' => 3, 'user_id' => self::MEMBER, 'moderator_id' => self::ADMIN, 'message_id' => 99, 'points' => 1, 'reason' => 'Rude', 'created_time' => 1000, 'expires_time' => 0]);

        foreach ([1, 2] as $click) {
            $this->runTask('unwarn', self::ADMIN, ['id' => 3], 'post', 'site');
            $this->assertSame([], $this->fetchAll('SELECT id FROM #__kunena_warnings'), "Click $click");
        }

        $this->assertContains(['COM_KUNENA_WARNING_REMOVED', 'success'], $this->messages);
    }
}
