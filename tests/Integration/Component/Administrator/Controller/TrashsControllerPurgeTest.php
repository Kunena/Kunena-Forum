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

use Exception;
use Joomla\CMS\Factory;
use Joomla\Event\DispatcherInterface;
use Kunena\Forum\Libraries\Event\KunenaBeforeDeleteEvent;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessage;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopic;
use Kunena\Tests\Integration\Component\ControllerTestCase;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * The purge of the trash, on the tables, with an item which cannot be deleted (a plugin refuses it): it stopped at that item. The
 * ones after it stayed in the trash (the purge task takes the oldest first, so every run stopped at the same one), and the counts
 * of what was deleted before it were not made again.
 */
final class TrashsControllerPurgeTest extends ControllerTestCase
{
    private const int MANAGER = 10;

    private const int AUTHOR = 20;

    protected array $superUsers = [self::MANAGER];

    protected array $rights = ['core.manage:com_kunena'];

    protected function controller(): string
    {
        return PurgeTestController::class;
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->user(self::MANAGER);
        $this->user(self::AUTHOR);
    }

    /**
     * The delete of the row with this id of this kind of object is refused by a plugin.
     */
    private function refuse(string $class, int $id): void
    {
        Factory::getContainer()->get(DispatcherInterface::class)->addListener(
            'onKunenaBeforeDelete',
            static function (KunenaBeforeDeleteEvent $event) use ($class, $id): void {
                if ($event->getArgument(0) === "com_kunena.$class" && (int) $event->getArgument(1)->id === $id) {
                    throw new Exception('Refused');
                }
            },
        );
    }

    /**
     * A message of a topic, with its text.
     */
    private function message(int $id, int $topic, int $hold): void
    {
        $this->insertRow('#__kunena_messages', [
            'id'      => $id, 'parent' => 0, 'thread' => $topic, 'catid' => self::CATEGORY, 'userid' => self::AUTHOR, 'name' => 'Author',
            'subject' => 'Topic', 'time' => 1000 + $id, 'hold' => $hold, 'ip' => '', 'deleted_time' => $hold ? 2000 : 0,
        ]);
        $this->insertRow('#__kunena_messages_text', ['mesid' => $id, 'message' => "Message $id"]);
    }

    private function topic(int $id, int $hold, int $post, int $attachments = 0): void
    {
        $this->insertRow('#__kunena_topics', [
            'id'            => $id, 'category_id' => self::CATEGORY, 'subject' => 'Topic', 'hold' => $hold, 'posts' => 1, 'attachments' => $attachments,
            'first_post_id' => $post, 'first_post_time' => 1000 + $post, 'last_post_id' => $post, 'last_post_time' => 1000 + $post,
        ]);
    }

    public function testTheMessagesAfterARefusedOneAreDeletedAndTheTopicIsCountedAgain(): void
    {
        // The count of the files is a wrong one: the recount after the purge makes it 0.
        $this->topic(1, 0, 1, 5);
        $this->message(1, 1, 0);
        $this->message(2, 1, 2);
        $this->message(3, 1, 2);
        $this->message(4, 1, 2);
        $this->refuse(KunenaMessage::class, 3);

        $this->runTask('purge', self::MANAGER, ['cid' => [2, 3, 4], 'type' => 'messages'], 'post', 'administrator');

        $this->assertSame([1, 3], array_keys($this->column('#__kunena_messages', 'hold')));
        $this->assertSame([1 => 0], $this->column('#__kunena_topics', 'attachments'));
        $this->assertOnlyMessage('Refused', 'error');
    }

    /**
     * Another administrator restored the topic and deleted the message for good while the list was open: the purge said "deleted", and the
     * restore said nothing.
     */
    #[TestWith(['purge', 'topics', 1])]
    #[TestWith(['purge', 'messages', 99999999])]
    #[TestWith(['restore', 'topics', 1])]
    #[TestWith(['restore', 'messages', 99999999])]
    public function testNothingIsDoneWithWhatIsNoMoreInTheTrash(string $task, string $type, int $id): void
    {
        $this->topic(1, 0, 1);
        $this->message(1, 1, 0);

        $this->runTask($task, self::MANAGER, ['cid' => [$id], 'type' => $type], 'post', 'administrator');

        $this->assertOnlyMessage('COM_KUNENA_A_NO_MESSAGES_SELECTED', 'notice');
        $this->assertSame([1 => 0], $this->column('#__kunena_topics', 'hold'));
    }

    public function testTheTopicsAfterARefusedOneAreDeleted(): void
    {
        // A wrong number of posts: the author is counted again after the last topic.
        Factory::getContainer()->get('DatabaseDriver')->setQuery('UPDATE #__kunena_users SET posts = 9 WHERE userid = ' . self::AUTHOR)->execute();

        foreach ([1, 2, 3] as $id) {
            $this->topic($id, 2, $id);
            $this->message($id, $id, 2);
        }

        $this->refuse(KunenaTopic::class, 2);

        $this->runTask('purge', self::MANAGER, ['cid' => [1, 2, 3], 'type' => 'topics'], 'post', 'administrator');

        $this->assertSame([2], array_keys($this->column('#__kunena_topics', 'hold')));
        $this->assertOnlyMessage('Refused', 'error');
        $this->assertSame(0, (int) $this->fetchAll('SELECT posts FROM #__kunena_users WHERE userid = ' . self::AUTHOR)[0]['posts']);
    }

    public function testAPurgeWithoutARefusalSaysThatItIsDone(): void
    {
        $this->topic(1, 0, 1);
        $this->message(1, 1, 0);
        $this->message(2, 1, 2);

        $this->runTask('purge', self::MANAGER, ['cid' => [2], 'type' => 'messages'], 'post', 'administrator');

        $this->assertSame([1], array_keys($this->column('#__kunena_messages', 'hold')));
        $this->assertOnlyMessage('COM_KUNENA_TRASH_DELETE_MESSAGES_DONE', 'success');
    }
}
