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
 * A post with only a private part has a mark as its text, an opening tag: public text which was added at an edit was never shown, and without its private part
 * the post still said that it has secure information.
 */
final class TopicControllerPrivateMarkTest extends ControllerTestCase
{
    private const int AUTHOR = 42;

    private const string MARK = '[PRIVATE=421700000000]';

    protected array $settings = ['pubWrite' => 1, 'userEdit' => 1, 'userEditTime' => 0, 'floodProtection' => 0, 'privateMessage' => 1, 'userDeleteMessage' => 2];

    protected function controller(): string
    {
        return TopicController::class;
    }

    public static function edits(): array
    {
        return [
            'public text behind the mark'   => [['message' => self::MARK . ' Hello all', 'message_private' => 'Secret'], 'Hello all', 0],
            'only the private text is left' => [['message' => self::MARK, 'message_private' => 'Secret'], '[PRIVATE=42]', 0],
            'only a private file is left'   => [['message' => self::MARK, 'message_private' => '', 'attachments' => [9 => 1], 'attachment' => [9 => 1], 'attachment_private' => ['9']], '[PRIVATE=42]', 0],
            'nothing is left'               => [['message' => self::MARK, 'message_private' => ''], self::MARK, 2],
            'a form without the field'      => [['message' => self::MARK], self::MARK, 0],
            'an old block with its end'     => [['message' => '[PRIVATE=7]Old[/PRIVATE] text', 'message_private' => ''], '[PRIVATE=7]Old[/PRIVATE] text', 0],
        ];
    }

    #[DataProvider('edits')]
    public function testTheMarkIsNotTheTextOfTheAuthor(array $form, string $text, int $hold): void
    {
        \defined('KPATH_FRAMEWORK') || \define('KPATH_FRAMEWORK', \dirname(__DIR__, 5) . '/src/libraries/kunena');

        $template         = $this->createStub(KunenaTemplate::class);
        $template->params = new Registry(['disableEmoticons' => '1']);
        $this->replace(KunenaTemplate::class, '_instances', ['agora' => $template]);
        $this->user(self::AUTHOR);
        $this->user(43);
        $this->insertRow('#__kunena_topics', [
            'id'            => 1, 'category_id' => self::CATEGORY, 'subject' => 'Topic', 'hold' => 0, 'posts' => 2, 'language' => '*',
            'first_post_id' => 1, 'first_post_time' => 1000, 'first_post_userid' => 43, 'last_post_id' => 2, 'last_post_time' => 1100, 'last_post_userid' => self::AUTHOR,
        ]);

        foreach ([1 => [43, 'Question'], 2 => [self::AUTHOR, self::MARK]] as $id => [$userid, $message]) {
            $this->insertRow('#__kunena_messages', ['id' => $id, 'parent' => $id - 1, 'thread' => 1, 'catid' => self::CATEGORY, 'userid' => $userid, 'name' => 'N', 'subject' => 'Topic', 'ip' => '', 'time' => 900 + 100 * $id, 'hold' => 0, 'notified' => 1]);
            $this->insertRow('#__kunena_messages_text', ['mesid' => $id, 'message' => $message]);
        }

        $this->runTask('edit', self::AUTHOR, ['catid' => self::CATEGORY, 'mesid' => 2, 'subject' => 'Topic'] + $form, 'post', 'site');

        $this->assertEquals(
            [['message' => $text, 'hold' => $hold]],
            $this->fetchAll('SELECT t.message, m.hold FROM #__kunena_messages AS m INNER JOIN #__kunena_messages_text AS t ON t.mesid = m.id WHERE m.id = 2'),
            json_encode($this->messages),
        );
    }
}
