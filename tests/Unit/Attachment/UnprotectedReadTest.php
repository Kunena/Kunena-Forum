<?php

/**
 * Kunena Component
 *
 * Regression test: a file without protection ("Protect Attachments" off, the default) is for who may read its message, and a file
 * which waits for its message for its uploader. The right of the file did not look at the message: its address
 * (view=attachment&id=N, the ids follow each other) gave the files of the closed categories and of the deleted messages to guests.
 *
 * @package         Kunena.Tests
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 **/

namespace Kunena\Tests\Unit\Attachment;

use Joomla\CMS\Factory;
use Kunena\Forum\Libraries\Attachment\KunenaAttachment;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessage;
use Kunena\Forum\Libraries\User\KunenaUser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class UnprotectedReadTest extends TestCase
{
    private const SRC = __DIR__ . '/../../../src';

    private const GUEST = 0;

    private const UPLOADER = 5;

    private const MEMBER = 7;

    protected function setUp(): void
    {
        \defined('_JEXEC') || \define('_JEXEC', 1);

        require_once __DIR__ . '/fixtures/read_stubs.php';
        require_once self::SRC . '/libraries/kunena/src/Database/KunenaDatabaseObject.php';
        require_once self::SRC . '/libraries/kunena/src/Attachment/KunenaAttachment.php';
    }

    /**
     * An unprotected file of the uploader (5), in a message which the reader may read or not, or without a message (0).
     */
    private function file(int $mesid, bool $readable, string $type): KunenaAttachment
    {
        $file = new class () extends KunenaAttachment {
            public ?KunenaMessage $message = null;

            public function __construct()
            {
                $this->_exists = true;
            }

            public function __destruct()
            {
            }

            public function getMessage(): KunenaMessage
            {
                return $this->message;
            }
        };

        $file->message   = new KunenaMessage($readable);
        $file->id        = 12;
        $file->mesid     = $mesid;
        $file->userid    = self::UPLOADER;
        $file->protected = 0;
        $file->filetype  = $type;

        return $file;
    }

    public static function filesOfMessages(): array
    {
        return [
            'a file, guest'     => ['application/pdf', self::GUEST, 401],
            'a picture, guest'  => ['image/png', self::GUEST, 401],
            'a file, member'    => ['application/pdf', self::MEMBER, 403],
            'a picture, member' => ['image/png', self::MEMBER, 403],
        ];
    }

    #[DataProvider('filesOfMessages')]
    public function testTheFileOfAMessageIsForWhoMayReadTheMessage(string $type, int $userid, int $code): void
    {
        $closed = $this->file(30, false, $type);
        $error  = $closed->tryAuthorise('read', new KunenaUser($userid), false);

        $this->assertNotNull($error, 'The message is closed for the reader.');
        $this->assertSame($code, $error->getCode());
        $this->assertSame(['attachment.read'], $closed->message->asked);

        $this->assertNull($this->file(30, true, $type)->tryAuthorise('read', new KunenaUser($userid), false));
    }

    public function testAnUploadWhichWaitsForItsMessageIsForItsUploader(): void
    {
        $file = $this->file(0, true, 'image/png');

        $this->assertNull($file->tryAuthorise('read', new KunenaUser(self::UPLOADER), false));
        $this->assertNotNull($file->tryAuthorise('read', new KunenaUser(self::MEMBER), false));
        $this->assertNotNull($file->tryAuthorise('read', new KunenaUser(self::GUEST), false));
    }

    public function testAGuestReadsTheUploadsOfHisSession(): void
    {
        $file         = $this->file(0, true, 'image/png');
        $file->userid = 0;

        $this->assertNotNull($file->tryAuthorise('read', new KunenaUser(self::GUEST), false), 'The upload of another guest.');

        Factory::$guestUploads = [12];

        $this->assertNull($file->tryAuthorise('read', new KunenaUser(self::GUEST), false));
    }

    public function testTheListOfTheBackendHasEveryFile(): void
    {
        // With the right to read, a page of the list lost the uploads which wait for their message and the files of a message which
        // is gone: nobody could delete them there.
        $source = file_get_contents(self::SRC . '/admin/src/Model/AttachmentsModel.php');

        $this->assertStringContainsString("KunenaAttachmentHelper::getById(\$ids, 'none')", $source);
    }
}
