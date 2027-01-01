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

namespace Kunena\Tests\Unit\Plugin\Kunena\Kunena;

use FilesystemIterator;
use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseInterface;
use Joomla\DI\Container;
use Joomla\Event\Dispatcher;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Integration\KunenaAvatar;
use Kunena\Forum\Libraries\User\KunenaUser;
use Kunena\Forum\Plugin\Kunena\Kunena\Helper\KunenaAvatarKunena;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionProperty;

/**
 * An avatar which GD can not make smaller (an animated WebP is accepted by the upload) is shown from its own file: the address was the one of
 * the smaller picture, which does not exist.
 */
#[RequiresPhpExtension('gd')]
final class KunenaAvatarKunenaNoResizeTest extends UnitTestCase
{
    private string $media = '';

    protected function tearDown(): void
    {
        if ($this->media === '') {
            return;
        }

        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->media, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);

        foreach ($files as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }

        rmdir($this->media);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testTheAddressIsTheOneOfAFile(): void
    {
        $this->requireJoomla();

        $this->media = str_replace('\\', '/', sys_get_temp_dir()) . '/kunena-avatar-' . bin2hex(random_bytes(4));
        $media = $this->media;
        \define('KPATH_MEDIA', $media);
        \define('KURL_MEDIA', '/media/kunena/');
        mkdir("$media/avatars/users", 0777, true);

        // The head of an animated WebP of 200 x 200, whose pictures GD does not read, and a still picture.
        $head = 'VP8X' . pack('V', 10) . "\x02\0\0\0" . substr(pack('V', 199), 0, 3) . substr(pack('V', 199), 0, 3) . 'ANIM' . pack('V', 6) . "\0\0\0\0\0\0";
        file_put_contents("$media/avatars/users/avatar1.webp", 'RIFF' . pack('V', \strlen($head) + 4) . 'WEBP' . $head);
        imagepng(imagecreatetruecolor(200, 200), "$media/avatars/users/avatar2.png");

        (new ReflectionProperty(KunenaConfig::class, 'instance'))->setValue(null, self::bare(KunenaConfig::class, ['config' => ['avatarQuality' => 75, 'avatarCrop' => 0]]));

        // The helper of the users asks for the user of the page when it is loaded: a guest.
        $application = $this->createStub(CMSApplicationInterface::class);
        $application->method('get')->willReturnArgument(1);
        $application->method('getDispatcher')->willReturn(new Dispatcher());
        $language = $this->createStub(Language::class);
        $language->method('getLocale')->willReturn(['en_GB.utf8']);
        $application->method('getLanguage')->willReturn($language);
        Factory::$application = $application;
        Factory::$language    = $language;
        $db                   = $this->createStub(DatabaseDriver::class);
        $db->method('getTableColumns')->willReturn(['userid' => 'int']);
        Factory::$container = (new Container())->set(DatabaseInterface::class, $db)->set('DatabaseDriver', $db);
        (new ReflectionProperty(KunenaAvatar::class, 'instance'))->setValue(null, new KunenaAvatar());

        class_exists(KunenaAvatarKunena::class) || require_once Files::path('src/plugins/plg_kunena_kunena/src/Helper/KunenaAvatarKunena.php');

        $files = [];

        foreach (['avatar1.webp', 'avatar2.png'] as $file) {
            $user    = self::bare(KunenaUser::class, ['userid' => 5, 'avatar' => "users/$file", 'timestamp' => 7]);
            $files[] = $address = @self::invoke(self::bare(KunenaAvatarKunena::class), '_getURL', $user, 72, 72);
            $this->assertFileExists(str_replace(['/media/kunena/', '?7'], ["$media/", ''], (string) $address));
        }

        $this->assertSame(['/media/kunena/avatars/users/avatar1.webp?7', '/media/kunena/avatars/resized/size72/users/avatar2.png?7'], $files);
    }
}
