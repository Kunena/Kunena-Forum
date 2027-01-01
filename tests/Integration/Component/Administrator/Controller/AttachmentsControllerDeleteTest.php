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
use Kunena\Forum\Administrator\Controller\AttachmentsController;
use Kunena\Tests\Integration\Component\ControllerTestCase;

/**
 * The delete of attachments in the backend, on the tables: several files of one message at once. The message is one object for the
 * request and kept the file which it had deleted already: the save for the second file stopped at the first one ("no access"), so
 * only one file was deleted for each message.
 */
final class AttachmentsControllerDeleteTest extends ControllerTestCase
{
    private const int MANAGER = 10;

    private const int AUTHOR = 20;

    protected array $superUsers = [self::MANAGER];

    protected array $rights = ['core.manage:com_kunena'];

    protected function controller(): string
    {
        return AttachmentsController::class;
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->user(self::MANAGER);
        $this->user(self::AUTHOR);
        $this->insertRow('#__kunena_topics', [
            'id'            => 1, 'category_id' => self::CATEGORY, 'subject' => 'Topic', 'hold' => 0, 'posts' => 1, 'attachments' => 3,
            'first_post_id' => 1, 'first_post_time' => 1000, 'last_post_id' => 1, 'last_post_time' => 1000,
        ]);
        $this->insertRow('#__kunena_messages', [
            'id'      => 1, 'parent' => 0, 'thread' => 1, 'catid' => self::CATEGORY, 'userid' => self::AUTHOR, 'name' => 'Author',
            'subject' => 'Topic', 'time' => 1000, 'hold' => 0, 'ip' => '',
        ]);
        $this->insertRow('#__kunena_messages_text', ['mesid' => 1, 'message' => 'Text [attachment=7]a.txt[/attachment] [attachment=8]b.txt[/attachment] [attachment=9]c.txt[/attachment]']);

        foreach ([7, 8, 9] as $id) {
            $this->insertRow('#__kunena_attachments', [
                'id'       => $id, 'mesid' => 1, 'userid' => self::AUTHOR, 'folder' => 'media/kunena/attachments/missing',
                'filename' => "missing-$id.txt", 'filename_real' => "missing-$id.txt", 'filetype' => 'text/plain', 'inline' => 1,
            ]);
        }
    }

    public function testSeveralFilesOfOneMessageAreAllDeleted(): void
    {
        $this->runTask('delete', self::MANAGER, ['cid' => [7, 8]], 'post', 'administrator');

        $this->assertOnlyMessage('COM_KUNENA_ATTACHMENTS_DELETED_SUCCESSFULLY', 'success');
        $this->assertSame([9], array_keys($this->column('#__kunena_attachments', 'mesid')));
        $this->assertSame([1 => 1], $this->column('#__kunena_topics', 'attachments'));
        $this->assertSame('Text   [attachment=9]c.txt[/attachment]', $this->fetchAll('SELECT message FROM #__kunena_messages_text')[0]['message']);
    }

    /**
     * An upload without a message which cannot be deleted (a plugin refuses it): the task stopped on an error page.
     */
    public function testARefusedUploadWithoutAMessageIsAnError(): void
    {
        foreach ([20, 21] as $id) {
            $this->insertRow('#__kunena_attachments', [
                'id'       => $id, 'mesid' => 0, 'userid' => self::AUTHOR, 'folder' => 'media/kunena/attachments/missing',
                'filename' => "missing-$id.txt", 'filename_real' => "missing-$id.txt", 'filetype' => 'text/plain',
            ]);
        }

        Factory::getContainer()->get(DispatcherInterface::class)->addListener('onKunenaBeforeDelete', static function ($event): void {
            if ((int) $event->getArgument(1)->id === 20) {
                throw new Exception('Refused');
            }
        });

        $this->runTask('delete', self::MANAGER, ['cid' => [20, 21]], 'post', 'administrator');

        $this->assertOnlyMessage('Refused', 'error');
        $this->assertSame([7, 8, 9, 20], array_keys($this->column('#__kunena_attachments', 'mesid')));
    }
}
