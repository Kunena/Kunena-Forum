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
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The approval of an edited first post gives the topic the new subject of the post. A moderator had given the topic a title of its own, and the author corrected
 * a typo in the text: the approval brought the old title back.
 */
final class ApprovedEditKeepsTopicTitleTest extends ControllerTestCase
{
    protected function controller(): string
    {
        return TopicController::class;
    }

    public static function edits(): array
    {
        return [
            'the title of a moderator stays'        => ['Printer does not start', 'help', 'help', 'Printer does not start'],
            'a new title of the author replaces it' => ['Printer does not start', 'help', 'Printer solved', 'Printer solved'],
            'a new subject of the author is used'   => ['help', 'help', 'My printer', 'My printer'],
        ];
    }

    #[DataProvider('edits')]
    public function testTheTitleOfTheTopic(string $topic, string $before, string $now, string $expected): void
    {
        $template         = $this->createStub(KunenaTemplate::class);
        $template->params = new Registry();
        $this->replace(KunenaTemplate::class, '_instances', ['agora' => $template]);
        $this->user(10);
        $this->user(20);
        $this->insertRow('#__kunena_user_categories', ['user_id' => 10, 'category_id' => self::CATEGORY, 'role' => 1, 'params' => '']);

        // The first post waits after an edit; the topic is public because of the reply.
        foreach ([1 => [20, 1, $now], 2 => [10, 0, 'Re: help']] as $id => [$userid, $hold, $subject]) {
            $this->insertRow('#__kunena_messages', ['id' => $id, 'parent' => $id - 1, 'thread' => 1, 'catid' => self::CATEGORY, 'userid' => $userid, 'name' => 'N', 'subject' => $subject, 'time' => $id * 1000, 'hold' => $hold, 'ip' => '', 'notified' => 1]);
            $this->insertRow('#__kunena_messages_text', ['mesid' => $id, 'message' => 'Text']);
        }

        $this->insertRow('#__kunena_topics', ['id' => 1, 'category_id' => self::CATEGORY, 'subject' => $topic, 'hold' => 0, 'posts' => 1, 'first_post_id' => 1, 'first_post_time' => 1000, 'first_post_userid' => 20,
            'last_post_id' => 2, 'last_post_time' => 2000, 'last_post_userid' => 10]);
        $this->insertRow('#__kunena_messages_history', ['message_id' => 1, 'edited_by' => 20, 'edited_time' => 1500, 'subject' => $before, 'message' => 'Txet']);

        $this->runTask('approve', 10, ['id' => 1, 'mesid' => 1], 'get', 'site');

        $this->assertEquals([['hold' => 0]], $this->fetchAll('SELECT hold FROM #__kunena_messages WHERE id = 1'), print_r($this->messages, true));
        $this->assertSame($expected, $this->fetchAll('SELECT subject FROM #__kunena_topics WHERE id = 1')[0]['subject']);
    }
}
