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

namespace Kunena\Tests\Integration\Component\Site\Controllers\Topic;

use Exception;
use Joomla\Input\Input;
use Kunena\Forum\Libraries\Attachment\KunenaAttachmentHelper;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessage;
use Kunena\Forum\Libraries\KunenaPrivate\Message\KunenaPrivateMessageFinder;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Forum\Site\Controllers\Topic\TopicPrivatePartTrait;
use Kunena\Tests\Integration\LibraryTestCase;
use ReflectionClass;

/**
 * The private part of an edited message (TopicPrivatePartTrait::editPrivate()): it is deleted when neither its text nor a file is
 * left. The files are the ones of the form, not the ones of the last save.
 */
final class TopicPrivatePartTraitTest extends LibraryTestCase
{
    protected array $settings = ['privateMessage' => 1, 'debug' => 0];

    protected function setUp(): void
    {
        parent::setUp();

        $this->user(42);
        $this->replace(KunenaAttachmentHelper::class, '_instances', []);
        KunenaPrivateMessageFinder::forget();

        // A message with a private text and no private file, and an upload of its author which is not in a message yet.
        $this->insertRow('#__kunena_private', [
            'id' => 7, 'parent_id' => 0, 'author_id' => 42, 'created_at' => '2026-01-01 00:00:00', 'subject' => 'Topic', 'body' => 'Secret', 'attachments' => 0, 'params' => '{}',
        ]);
        $this->insertRow('#__kunena_private_post_map', ['private_id' => 7, 'message_id' => 5]);
        // A file of another private part: the table is emptied after each test, as the ones which got a row here are.
        $this->insertRow('#__kunena_private_attachment_map', ['private_id' => 99, 'attachment_id' => 99]);
        $this->insertRow('#__kunena_attachments', [
            'id' => 1, 'mesid' => 5, 'userid' => 42, 'hash' => '', 'size' => 1, 'folder' => 'media/kunena/attachments/none', 'protected' => 32,
            'filetype' => 'image/png', 'filename' => 'file.png', 'filename_real' => 'file.png', 'caption' => '',
        ]);
    }

    /**
     * Save the edit form of the message.
     *
     * @param   string  $body   The text of the private part.
     * @param   string  $files  The private files, as the form sends them.
     * @param   string  $text   The text of the message.
     */
    private function edit(string $body, string $files, string $text = 'Public'): void
    {
        $message = (new ReflectionClass(KunenaMessage::class))->newInstanceWithoutConstructor();

        foreach (['id' => 5, 'thread' => 1, 'catid' => 2, 'userid' => 42, 'subject' => 'Topic', 'message' => $text] as $name => $value) {
            $message->{$name} = $value;
        }

        $controller = new class () {
            use TopicPrivatePartTrait;

            public mixed $me = null;

            public mixed $config = null;

            public mixed $input = null;

            public mixed $db = null;

            public function edit(KunenaMessage $message, string $body): void
            {
                $this->editPrivate($message, $body);
            }
        };
        $controller->me     = KunenaUserHelper::get(42);
        $controller->config = (object) $this->settings;
        $controller->input  = new Input(['attachment_private' => $files]);
        $controller->db     = $this->getDBDriver();
        $controller->edit($message, $body);
    }

    public function testAPrivatePartWhoseTextMakesWayForAFileIsKept(): void
    {
        $this->edit('', '1');

        $this->assertSame([['id' => 7, 'body' => '', 'attachments' => 1]], array_map(
            static fn (array $row): array => ['id' => (int) $row['id'], 'body' => $row['body'], 'attachments' => (int) $row['attachments']],
            $this->fetchAll('SELECT id, body, attachments FROM #__kunena_private'),
        ));
        $this->assertSame([1], array_map(intval(...), array_column($this->fetchAll('SELECT attachment_id FROM #__kunena_private_attachment_map WHERE private_id = 7'), 'attachment_id')));
    }

    public function testAPrivatePartWithNothingLeftIsDeleted(): void
    {
        $this->edit('', '');

        $this->assertSame([], $this->fetchAll('SELECT id FROM #__kunena_private'));
    }

    /**
     * The form names a private file which was removed before the message was sent: no private part is made of nothing.
     */
    public function testARemovedPrivateFileMakesNoPrivatePart(): void
    {
        $this->getDBDriver()->setQuery('DELETE FROM #__kunena_private')->execute();
        $this->getDBDriver()->setQuery('DELETE FROM #__kunena_private_post_map')->execute();

        $this->edit('', '404');

        $this->assertSame([], $this->fetchAll('SELECT id FROM #__kunena_private'));
    }

    /**
     * The text "0" is a text: an edit of a message with it deleted the private part, and a private text "0" was not saved.
     */
    public function testTheTextZeroIsAText(): void
    {
        $this->edit('Secret', '', '0');
        $this->assertSame(['Secret'], array_column($this->fetchAll('SELECT body FROM #__kunena_private'), 'body'));

        $this->edit('0', '');
        $this->assertSame(['0'], array_column($this->fetchAll('SELECT body FROM #__kunena_private'), 'body'));
    }

    /**
     * A private text which the database refuses is told: the page said that the message was edited.
     */
    public function testAPrivateTextWhichIsNotSavedIsTold(): void
    {
        $db    = $this->getDBDriver();
        $error = null;
        $db->getConnection()->query($db->replacePrefix("CREATE TRIGGER #__kunena_refuse BEFORE UPDATE ON #__kunena_private FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Refused'"));

        try {
            $this->edit('New secret', '');
        } catch (Exception $e) {
            $error = $e;
        } finally {
            $db->getConnection()->query($db->replacePrefix('DROP TRIGGER #__kunena_refuse'));
        }

        $this->assertStringContainsString('Refused', (string) $error?->getMessage());

        $this->assertSame(['Secret'], array_column($this->fetchAll('SELECT body FROM #__kunena_private'), 'body'));
    }
}
