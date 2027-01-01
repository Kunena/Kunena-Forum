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

namespace Kunena\Forum\Plugin\Kunena\Inbox\Helper;

function is_uploaded_file(string $file): bool
{
    return $file === 'upload' || \is_uploaded_file($file);
}

/**
 * A server which cannot make the folder of the files.
 */
function is_dir(string $folder): bool
{
    return !str_ends_with($folder, '/media/kunena/inbox') && \is_dir($folder);
}

function mkdir(string $folder): bool
{
    return false;
}

namespace Kunena\Tests\Unit\Plugin\Kunena\Inbox;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Plugin\Kunena\Inbox\Helper\InboxAttachments;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use ReflectionProperty;
use RuntimeException;

/**
 * A file which the server cannot store is refused before the message is sent (check() runs before it, store() after it).
 */
final class InboxAttachmentsFolderTest extends UnitTestCase
{
    private function check(string $name, string $types): string
    {
        $this->requireJoomla();

        Factory::$language = $this->createStub(Language::class);
        Factory::$language->method('_')->willReturnArgument(0);
        $config = self::bare(KunenaConfig::class, ['config' => ['imageTypes' => 'png', 'fileTypes' => $types, 'imageSize' => 100, 'fileSize' => 100]]);
        (new ReflectionProperty(KunenaConfig::class, 'instance'))->setValue(null, $config);

        try {
            InboxAttachments::check([['name' => $name, 'tmp_name' => 'upload', 'error' => UPLOAD_ERR_OK, 'size' => 10]], new Registry());
        } catch (RuntimeException $e) {
            return $e->getMessage();
        }

        return '';
    }

    /**
     * A type of two parts, as the list of the forum has them. (Behind the check of the type comes the one of the folder, which fails here.)
     */
    #[RunInSeparateProcess]
    public function testATypeOfTwoPartsIsAllowed(): void
    {
        $folder = 'PLG_KUNENA_INBOX_ERROR';
        $type   = 'PLG_KUNENA_INBOX_ERROR_FILE_TYPE';

        $this->assertSame($folder, $this->check('Backup.TAR.GZ', 'txt, tar.gz'));
        $this->assertSame($folder, $this->check('note.txt', 'txt,tar.gz'));
        $this->assertSame($type, $this->check('backup.gz', 'txt,tar.gz'));
        $this->assertSame($type, $this->check('mytar.gz', 'txt,tar.gz'));
        $this->assertSame($type, $this->check('note.txt.php', 'txt,php,txt.php'));
    }

    #[RunInSeparateProcess]
    public function testAFolderWhichCannotBeWrittenRefusesTheMessage(): void
    {
        $this->requireJoomla();

        Factory::$language = $this->createStub(Language::class);
        Factory::$language->method('_')->willReturnArgument(0);
        $config = self::bare(KunenaConfig::class, ['config' => ['imageTypes' => 'png', 'fileTypes' => 'txt', 'imageSize' => 100, 'fileSize' => 100]]);
        (new ReflectionProperty(KunenaConfig::class, 'instance'))->setValue(null, $config);

        $this->expectException(RuntimeException::class);

        InboxAttachments::check([['name' => 'note.txt', 'tmp_name' => 'upload', 'error' => UPLOAD_ERR_OK, 'size' => 10]], new Registry());
    }
}
