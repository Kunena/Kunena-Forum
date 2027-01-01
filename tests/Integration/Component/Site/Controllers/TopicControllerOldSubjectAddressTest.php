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
use Kunena\Forum\Libraries\Template\KunenaTemplate;
use Kunena\Forum\Site\Controllers\TopicController;
use Kunena\Tests\Integration\Component\ControllerTestCase;

/**
 * "Prevent posting with URL in title" is about the title which somebody writes: a topic with an address in its title from before the
 * option took no reply and no edit any more, although the subject of a reply is the one of the message it answers.
 */
final class TopicControllerOldSubjectAddressTest extends ControllerTestCase
{
    private const int AUTHOR = 42;

    private const string TITLE = 'www.example.com is down';

    protected array $settings = ['pubWrite' => 1, 'urlSubjectTopic' => 1, 'allowChangeSubject' => 1, 'userEdit' => 1];

    protected function controller(): string
    {
        return TopicController::class;
    }

    protected function setUp(): void
    {
        parent::setUp();

        // The file of the parser loads its library.
        \defined('KPATH_FRAMEWORK') || \define('KPATH_FRAMEWORK', \dirname(__DIR__, 5) . '/src/libraries/kunena');

        $template         = $this->createStub(KunenaTemplate::class);
        $template->params = new Registry(['disableEmoticons' => '1']);
        $this->replace(KunenaTemplate::class, '_instances', ['agora' => $template]);
        $this->user(self::AUTHOR);
        $this->insertRow('#__kunena_topics', [
            'id'            => 1, 'category_id' => self::CATEGORY, 'subject' => self::TITLE, 'hold' => 0, 'posts' => 1, 'language' => '*',
            'first_post_id' => 1, 'first_post_time' => 1000, 'first_post_userid' => self::AUTHOR,
            'last_post_id'  => 1, 'last_post_time' => 1000, 'last_post_userid' => self::AUTHOR,
        ]);
        $this->insertRow('#__kunena_messages', [
            'id'   => 1, 'parent' => 0, 'thread' => 1, 'catid' => self::CATEGORY, 'userid' => self::AUTHOR, 'name' => 'Author', 'subject' => self::TITLE,
            'time' => time() - 60, 'hold' => 0, 'ip' => '', 'notified' => 1,
        ]);
        $this->insertRow('#__kunena_messages_text', ['mesid' => 1, 'message' => 'Message']);
    }

    private function subjectRefused(string $task, array $request): bool
    {
        $this->runTask($task, self::AUTHOR, $request + ['catid' => self::CATEGORY, 'message' => 'My answer'], 'post', 'site');

        return str_contains(json_encode($this->messages), 'COM_KUNENA_TOPIC_MESSAGES_ERROR_URL_IN_SUBJECT');
    }

    public function testAReplyWithTheSubjectOfTheTopicIsTaken(): void
    {
        $this->assertFalse($this->subjectRefused('post', ['parentid' => 1, 'subject' => 'Re: ' . self::TITLE]));
    }

    public function testAReplyWithAnotherAddressIsRefused(): void
    {
        $this->assertTrue($this->subjectRefused('post', ['parentid' => 1, 'subject' => 'See www.example.org']));
    }

    public function testAnEditWhichKeepsTheSubjectIsTaken(): void
    {
        $this->assertFalse($this->subjectRefused('edit', ['mesid' => 1, 'subject' => self::TITLE]));
    }

    public function testAnEditWithAnotherAddressIsRefused(): void
    {
        $this->assertTrue($this->subjectRefused('edit', ['mesid' => 1, 'subject' => 'See www.example.org']));
    }
}
