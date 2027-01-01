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

namespace Kunena\Tests\Integration\Component\Administrator\Controller;

use Joomla\CMS\Factory;
use Kunena\Forum\Administrator\Controller\TopicController;
use Kunena\Tests\Integration\Component\ControllerTestCase;

/**
 * A moderator can give a topic another title than its first message has. The page "Edit topic" of the backend, with a corrected text of
 * that message, put the old title back.
 */
final class TopicControllerTitleTest extends ControllerTestCase
{
    protected function controller(): string
    {
        return TopicController::class;
    }

    public function testACorrectedTextLeavesTheTitleOfTheTopic(): void
    {
        $this->user(10);
        $this->superUsers = [10];
        Factory::$language->method('getPluralSuffixes')->willReturn(['1']);
        $this->user(20);
        $this->insertRow('#__kunena_topics', ['id' => 1, 'category_id' => self::CATEGORY, 'subject' => 'Title of the moderator', 'posts' => 1, 'first_post_id' => 1, 'first_post_time' => 1000, 'first_post_userid' => 20, 'last_post_id' => 1, 'last_post_time' => 1000, 'last_post_userid' => 20]);
        $this->insertRow('#__kunena_messages', ['id' => 1, 'thread' => 1, 'catid' => self::CATEGORY, 'userid' => 20, 'name' => 'Name 20', 'subject' => 'Old title', 'time' => 1000, 'ip' => '']);
        $this->insertRow('#__kunena_messages_text', ['mesid' => 1, 'message' => 'A tpyo']);

        $this->store('Old title', 'A typo');
        $this->assertSame(['A typo', 'Title of the moderator'], $this->stored());

        $this->store('New title', 'A typo');
        $this->assertSame(['A typo', 'New title'], $this->stored());
    }

    private function store(string $subject, string $message): void
    {
        $this->runTask('apply', 10, ['id' => 1, 'topic' => [], 'messages' => [1 => ['subject' => $subject, 'message' => $message]]], 'post', 'administrator');
    }

    private function stored(): array
    {
        return array_values($this->fetchAll('SELECT x.message, t.subject FROM #__kunena_topics t JOIN #__kunena_messages_text x ON x.mesid = 1 WHERE t.id = 1')[0]);
    }
}
