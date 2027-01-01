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
 * A reply with another subject renames the topic of its author. A scheduled reply is hidden until its time: its topic had the new title at
 * once, in all the lists.
 */
final class TopicControllerScheduledSubjectTest extends ControllerTestCase
{
    private const int AUTHOR = 42;

    protected array $settings = ['pubWrite' => 1, 'floodProtection' => 0, 'allowChangeSubject' => 1];

    protected function controller(): string
    {
        return TopicController::class;
    }

    private function reply(array $request): array
    {
        \defined('KPATH_FRAMEWORK') || \define('KPATH_FRAMEWORK', \dirname(__DIR__, 5) . '/src/libraries/kunena');

        $template         = $this->createStub(KunenaTemplate::class);
        $template->params = new Registry(['disableEmoticons' => '1']);
        $this->replace(KunenaTemplate::class, '_instances', ['agora' => $template]);
        $this->user(self::AUTHOR);
        $this->insertRow('#__kunena_topics', [
            'id'            => 1, 'category_id' => self::CATEGORY, 'subject' => 'Old title', 'hold' => 0, 'posts' => 1, 'language' => '*',
            'first_post_id' => 1, 'first_post_time' => 1000, 'first_post_userid' => self::AUTHOR, 'last_post_id' => 1, 'last_post_time' => 1000, 'last_post_userid' => self::AUTHOR,
        ]);
        $this->insertRow('#__kunena_messages', ['id' => 1, 'parent' => 0, 'thread' => 1, 'catid' => self::CATEGORY, 'userid' => self::AUTHOR, 'name' => 'Name', 'subject' => 'Old title', 'ip' => '', 'time' => 1000, 'hold' => 0, 'notified' => 1]);
        $this->insertRow('#__kunena_messages_text', ['mesid' => 1, 'message' => 'Message']);
        $this->runTask('post', self::AUTHOR, $request + ['catid' => self::CATEGORY, 'parentid' => 1, 'subject' => 'New title', 'message' => 'A reply'], 'post', 'site');

        return array_map(array_values(...), array_merge(
            $this->fetchAll('SELECT subject FROM #__kunena_topics'),
            array_map(static fn (array $row): array => [(int) $row['hold']], $this->fetchAll('SELECT hold FROM #__kunena_messages WHERE id > 1')),
        ));
    }

    public function testAReplyRenamesTheTopic(): void
    {
        $this->assertSame([['New title'], [0]], $this->reply([]), json_encode($this->messages));
    }

    public function testAScheduledReplyDoesNotRenameTheTopic(): void
    {
        $this->assertSame([['Old title'], [1]], $this->reply(['scheduled_time' => date('Y-m-d\TH:i', time() + 172800)]), json_encode($this->messages));
    }
}
