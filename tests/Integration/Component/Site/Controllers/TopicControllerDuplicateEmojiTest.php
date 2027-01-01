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
 * The same post twice within five minutes is a double click. For the database all the emoji are the same letter, and so are "o" and "ö": who answered
 * with a thumb in one topic and with a laugh in the next one lost his second post.
 */
final class TopicControllerDuplicateEmojiTest extends ControllerTestCase
{
    private const int AUTHOR = 42;

    protected array $settings = ['pubWrite' => 1, 'floodProtection' => 0];

    protected function controller(): string
    {
        return TopicController::class;
    }

    public static function posts(): array
    {
        return [
            'another emoji'  => ['👍', '😂', 1],
            'another letter' => ['schon', 'schön', 1],
            'the same'       => ['👍', '👍', 0],
        ];
    }

    #[DataProvider('posts')]
    public function testOnlyTheSameTextIsADuplicate(string $first, string $second, int $posted): void
    {
        \defined('KPATH_FRAMEWORK') || \define('KPATH_FRAMEWORK', \dirname(__DIR__, 5) . '/src/libraries/kunena');

        $template         = $this->createStub(KunenaTemplate::class);
        $template->params = new Registry(['disableEmoticons' => '1']);
        $this->replace(KunenaTemplate::class, '_instances', ['agora' => $template]);
        $this->user(self::AUTHOR);
        // As the connection of Joomla.
        $this->getDBDriver()->setQuery("SET NAMES utf8mb4")->execute();

        // The first topic has the first post, the reply goes to the second one.
        foreach ([1 => [$first, time() - 60], 2 => ['Question', 1000]] as $id => [$text, $time]) {
            $this->insertRow('#__kunena_topics', [
                'id'            => $id, 'category_id' => self::CATEGORY, 'subject' => 'Topic', 'hold' => 0, 'posts' => 1, 'language' => '*',
                'first_post_id' => $id, 'first_post_time' => $time, 'first_post_userid' => self::AUTHOR, 'last_post_id' => $id, 'last_post_time' => $time, 'last_post_userid' => self::AUTHOR,
            ]);
            $this->insertRow('#__kunena_messages', ['id' => $id, 'parent' => 0, 'thread' => $id, 'catid' => self::CATEGORY, 'userid' => self::AUTHOR, 'name' => 'Name', 'subject' => 'Topic', 'ip' => '', 'time' => $time, 'hold' => 0, 'notified' => 1]);
            $this->insertRow('#__kunena_messages_text', ['mesid' => $id, 'message' => $text]);
        }

        $this->runTask('post', self::AUTHOR, ['catid' => self::CATEGORY, 'parentid' => 2, 'subject' => 'Topic', 'message' => $second], 'post', 'site');

        $this->assertCount($posted, $this->fetchAll('SELECT id FROM #__kunena_messages WHERE id > 2'), json_encode($this->messages));
    }
}
