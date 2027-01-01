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
use Joomla\Event\DispatcherInterface;
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Template\KunenaTemplate;
use Kunena\Forum\Site\Controllers\UserController;
use Kunena\Tests\Integration\Component\ControllerTestCase;

/**
 * A moderator bans a spammer and deletes the posts, while another one deletes a topic of the spammer: the category was counted down twice, and
 * the posts of that topic did not come back with it.
 */
final class BanWhileTopicIsDeletedTest extends ControllerTestCase
{
    private const int MODERATOR = 10;

    private const int SPAMMER = 43;

    protected function controller(): string
    {
        return UserController::class;
    }

    public function testTheCategoryIsCountedOnce(): void
    {
        \defined('KPATH_FRAMEWORK') || \define('KPATH_FRAMEWORK', \dirname(__DIR__, 5) . '/src/libraries/kunena');

        $template         = $this->createStub(KunenaTemplate::class);
        $template->params = new Registry(['disableEmoticons' => '1']);
        $this->replace(KunenaTemplate::class, '_instances', ['agora' => $template]);
        $this->user(self::MODERATOR);
        $this->user(self::SPAMMER, ['posts' => 2]);
        $this->user(42, ['posts' => 1]);
        $this->insertRow('#__kunena_user_categories', ['user_id' => self::MODERATOR, 'category_id' => 0, 'role' => 2, 'params' => '']);
        $this->superUsers = [self::MODERATOR];

        foreach ([1 => self::SPAMMER, 2 => self::SPAMMER, 3 => 42] as $id => $user) {
            $this->insertRow('#__kunena_topics', [
                'id'            => $id, 'category_id' => self::CATEGORY, 'subject' => "Topic $id", 'hold' => 0, 'posts' => 1, 'language' => '*',
                'first_post_id' => $id, 'first_post_time' => 1000 + $id, 'first_post_userid' => $user,
                'last_post_id'  => $id, 'last_post_time' => 1000 + $id, 'last_post_userid' => $user,
            ]);
            $this->insertRow('#__kunena_messages', [
                'id'   => $id, 'parent' => 0, 'thread' => $id, 'catid' => self::CATEGORY, 'userid' => $user, 'name' => 'Name', 'subject' => "Topic $id",
                'time' => 1000 + $id, 'hold' => 0, 'ip' => '', 'notified' => 1,
            ]);
            $this->insertRow('#__kunena_messages_text', ['mesid' => $id, 'message' => "Message $id"]);
        }

        $sql = fn (string $query) => $this->getDBDriver()->setQuery($query)->execute();
        $sql('UPDATE #__kunena_categories SET numTopics = 3, numPosts = 3, last_topic_id = 3, last_post_id = 3, last_post_time = 1003 WHERE id = ' . self::CATEGORY);

        // What the delete of the other topic writes, while the first post is saved.
        $other = null;
        Factory::getContainer()->get(DispatcherInterface::class)->addListener('onKunenaAfterSave', function ($event) use (&$other, $sql): void {
            if ($other === null) {
                $other = 3 - (int) $event->getItem()->thread;
                $sql("UPDATE #__kunena_messages SET hold = 3 WHERE thread = $other");
                $sql("UPDATE #__kunena_topics SET hold = 3 WHERE id = $other");
                $sql('UPDATE #__kunena_categories SET numTopics = numTopics - 1, numPosts = numPosts - 1 WHERE id = ' . self::CATEGORY);
            }
        });
        $this->runTask('ban', self::MODERATOR, ['userid' => self::SPAMMER, 'bandelposts' => 1, 'reason_public' => 'spam', 'block' => 0, 'expiration' => ''], 'post', 'site');

        $this->assertContains($other, [1, 2], json_encode($this->messages));
        $this->assertEquals([['numTopics' => 1, 'numPosts' => 1]], $this->fetchAll('SELECT numTopics, numPosts FROM #__kunena_categories WHERE id = ' . self::CATEGORY));
        $hold = array_map(intval(...), $this->column('#__kunena_messages', 'hold'));
        $this->assertSame([3, 0], [$hold[$other], $hold[3]]);
        $this->assertNotSame(0, $hold[3 - $other]);
    }
}
