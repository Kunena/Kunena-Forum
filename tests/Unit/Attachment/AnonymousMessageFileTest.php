<?php

/**
 * Kunena Component
 *
 * Regression test: the files of an anonymous message do not name its author. They are stored in the folder of the user who
 * uploaded them (media/kunena/attachments/<user id>), and that address was given to every reader of the message.
 *
 * @package  Kunena.Tests
 * @license  https://www.gnu.org/copyleft/gpl.html GNU/GPL
 **/

namespace Kunena\Tests\Unit\Attachment;

use Kunena\Forum\Libraries\Attachment\KunenaAttachment;
use Kunena\Forum\Libraries\Database\KunenaDatabaseObject;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessage;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageHelper;
use Kunena\Tests\Unit\BBCode\Fixtures\GenericConfig;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class AnonymousMessageFileTest extends TestCase
{
    private const SRC = __DIR__ . '/../../../src';

    private const AUTHOR = 42;

    /**
     * The folder of the user who uploaded the files, as the attachment has it (relative to the root of the site).
     */
    private string $folder = '';

    protected function setUp(): void
    {
        \defined('_JEXEC') || \define('_JEXEC', 1);
        \defined('JPATH_ROOT') || \define('JPATH_ROOT', sys_get_temp_dir());

        // With a Joomla installation (KUNENA_TEST_JOOMLA) in its own folder for temporary files.
        $this->folder = (is_dir(JPATH_ROOT . '/tmp') ? 'tmp/' : '') . 'kunena-anonymous-' . bin2hex(random_bytes(6)) . '/attachments/42';

        require_once __DIR__ . '/fixtures/anonymous_stubs.php';
        require_once __DIR__ . '/../BBCode/fixtures/generic_config.php';
        class_alias(GenericConfig::class, 'Kunena\Forum\Libraries\Config\KunenaConfig');
        require_once self::SRC . '/libraries/kunena/src/Attachment/KunenaAttachmentHelper.php';
        require_once self::SRC . '/libraries/kunena/src/Attachment/KunenaAttachment.php';

        foreach (['', '/thumb', '/raw'] as $copy) {
            mkdir(JPATH_ROOT . '/' . $this->folder . $copy, 0777, true);
            file_put_contents(JPATH_ROOT . '/' . $this->folder . $copy . '/photo.png', 'content' . $copy);
        }
    }

    protected function tearDown(): void
    {
        $folder = JPATH_ROOT . '/' . $this->folder;

        foreach (['/thumb', '/raw', ''] as $copy) {
            foreach (glob($folder . $copy . '/*') ?: [] as $file) {
                is_file($file) && unlink($file);
            }

            rmdir($folder . $copy);
        }

        rmdir(\dirname($folder));
        rmdir(\dirname($folder, 2));
    }

    private function attachment(int $messageUser, string $type = 'image/png'): KunenaAttachment
    {
        $message                          = new KunenaMessage();
        $message->userid                  = $messageUser;
        KunenaMessageHelper::$messages[3] = $message;

        $attachment                = (new \ReflectionClass(KunenaAttachment::class))->newInstanceWithoutConstructor();
        $attachment->id            = 7;
        $attachment->userid        = self::AUTHOR;
        $attachment->mesid         = 3;
        $attachment->protected     = 0;
        $attachment->folder        = $this->folder;
        $attachment->filename      = 'photo.png';
        $attachment->filename_real = 'photo.png';
        $attachment->filetype      = $type;

        return $attachment;
    }

    public function testTheAddressOfAFileOfAnAnonymousMessageHasNoFolder(): void
    {
        GenericConfig::$values['attachmentProtection'] = 0;
        $attachment                                    = $this->attachment(0);

        foreach ([false, true] as $thumb) {
            $url = $attachment->getUrl($thumb, true, false);

            $this->assertStringNotContainsString('attachments/42', $url);
            $this->assertStringContainsString('view=attachment&id=7', $url);
        }
    }

    public function testTheAddressOfAPdfOfAnAnonymousMessageHasNoFolderWithTheProtectionOn(): void
    {
        GenericConfig::$values['attachmentProtection'] = 1;

        $url = $this->attachment(0, 'application/pdf')->getUrl(false, true, false);

        $this->assertStringNotContainsString('attachments/42', $url);
        $this->assertStringContainsString('view=attachment&id=7', $url);
    }

    public function testTheFileOfAnAnonymousMessageIsStoredUnderARandomName(): void
    {
        $attachment = $this->attachment(0);
        $folder     = JPATH_ROOT . '/' . $this->folder;

        $this->assertTrue($attachment->save());
        $this->assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $attachment->filename);

        foreach (['', '/thumb', '/raw'] as $copy) {
            $this->assertFileDoesNotExist($folder . $copy . '/photo.png');
            $this->assertSame('content' . $copy, file_get_contents($folder . $copy . '/' . $attachment->filename));
        }

        // The users still see the name of the upload, and the random name stays with the next save.
        $this->assertSame('photo.png', $attachment->getFilename());
        $this->assertSame('png', $attachment->getExtension());

        $name = $attachment->filename;
        $attachment->save();
        $this->assertSame($name, $attachment->filename);
    }

    public function testTheFileKeepsItsNameWhenTheRowIsNotSaved(): void
    {
        KunenaDatabaseObject::$stored = false;
        $attachment                   = $this->attachment(0);

        $this->assertFalse($attachment->save());
        $this->assertSame('photo.png', $attachment->filename);

        foreach (['', '/thumb', '/raw'] as $copy) {
            $this->assertFileExists(JPATH_ROOT . '/' . $this->folder . $copy . '/photo.png');
        }
    }

    public function testTheFileOfAMemberKeepsItsAddressAndItsName(): void
    {
        GenericConfig::$values['attachmentProtection'] = 0;
        $attachment                                    = $this->attachment(self::AUTHOR);

        $this->assertTrue($attachment->save());
        $this->assertSame('photo.png', $attachment->filename);
        $this->assertSame('https://forum.example/' . $this->folder . '/photo.png', $attachment->getUrl());
    }
}
