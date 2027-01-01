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

namespace Kunena\Tests\Unit\Libraries\Kunena\Upload;

use Joomla\CMS\Factory;
use Kunena\Forum\Libraries\Upload\KunenaUpload;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use ReflectionProperty;

/**
 * SVG stays forbidden for every upload: the configuration cannot allow it through addExtensions(), only the avatar upload
 * allows it with allowSvgAvatar() (the file is cleaned before it is stored).
 *
 * The temporary name of an upload is an HMAC-SHA256 keyed with the site secret over the file name, user id, session token and
 * extension, each with its length in front (issue #7459).
 */
final class KunenaUploadTest extends UnitTestCase
{
    private const string SECRET = 'site-secret';

    private const string TOKEN = '0123456789abcdef0123456789abcdef';

    /**
     * The application which the test replaces, put back after the test.
     */
    private array $saved = [];

    protected function tearDown(): void
    {
        if ($this->saved) {
            Factory::$application = $this->saved['application'];
            $this->saved          = [];
        }
    }

    /**
     * A numbered picture may be the picture 0: PHP takes the name "0" for an empty one, and "0.jpg" was refused as a wrong type of file.
     */
    public function testAFileWithTheNameZeroHasAName(): void
    {
        $this->requireJoomla();

        $upload = new KunenaUpload();
        $upload->addExtensions(['jpg', 'png']);

        $this->assertSame(['0', 'jpg'], $upload->splitFilename('0.jpg'));
        $this->assertSame(['10', 'PNG'], $upload->splitFilename('10.PNG'));
    }

    private static function validExtensions(KunenaUpload $upload): array
    {
        return (new ReflectionProperty(KunenaUpload::class, 'validExtensions'))->getValue($upload);
    }

    /**
     * Replace the application with one which has the given secret, user id and session token.
     */
    private function application(string $secret, int $userId, string $token): void
    {
        // Factory is a class of Joomla.
        $this->requireJoomla();

        if (!$this->saved) {
            $this->saved = ['application' => Factory::$application];
        }

        Factory::$application = new readonly class ($secret, $userId, $token) {
            public function __construct(private string $secret, private int $userId, private string $token)
            {
            }

            public function get($name, $default = null)
            {
                return $name === 'secret' ? $this->secret : $default;
            }

            public function getIdentity(): object
            {
                return (object) ['id' => $this->userId];
            }

            public function getSession(): object
            {
                return new readonly class ($this->token) {
                    public function __construct(private string $token)
                    {
                    }

                    public function getToken(): string
                    {
                        return $this->token;
                    }
                };
            }
        };
    }

    private function protectedName(string $filename, string $secret = self::SECRET, int $userId = 42, string $token = self::TOKEN): string
    {
        $this->application($secret, $userId, $token);

        $upload = self::bare(KunenaUpload::class);
        $upload->addExtensions(['png']);

        return $upload->getProtectedFilename($filename);
    }

    public function testAddExtensionsNeverAllowsSvg(): void
    {
        $upload = self::bare(KunenaUpload::class);
        $upload->addExtensions(['png', 'svg', '.SVG']);

        $extensions = self::validExtensions($upload);

        $this->assertContains('.png', $extensions);
        $this->assertNotContains('.svg', array_map(strtolower(...), $extensions));
    }

    public function testAllowSvgAvatarAllowsSvg(): void
    {
        $upload = self::bare(KunenaUpload::class);
        $upload->addExtensions(['png', 'svg']);

        $this->assertSame($upload, $upload->allowSvgAvatar());

        $extensions = self::validExtensions($upload);

        $this->assertContains('.png', $extensions);
        $this->assertContains('.svg', $extensions);
    }

    public function testProtectedFilenameIsStable(): void
    {
        $this->assertSame($this->protectedName('file.png'), $this->protectedName('file.png'));
    }

    /**
     * Two pictures from the clipboard (both image.png) which are sent at once: they were written into one temporary file.
     */
    public function testTwoUploadsOfOneNameHaveTheirOwnFiles(): void
    {
        $this->application(self::SECRET, 42, self::TOKEN);
        $this->assertTrue(property_exists(KunenaUpload::class, 'uploadId'), 'the name knows the upload');

        $name = static function (string $id): string {
            $upload = self::bare(KunenaUpload::class, ['uploadId' => $id]);
            $upload->addExtensions(['png']);

            return $upload->getProtectedFilename('image.png');
        };

        $this->assertNotSame($name('a1'), $name('b2'));
        $this->assertSame($name('a1'), $name('a1'), 'the parts of one upload meet in one file');
        $this->assertSame($this->protectedName('image.png'), $name(''), 'without an id as before');
    }

    public function testProtectedFilenameChangesWithEachInput(): void
    {
        $name = $this->protectedName('file.png');

        $this->assertNotSame($name, $this->protectedName('other.png'));
        $this->assertNotSame($name, $this->protectedName('file.png', userId: 43));
        $this->assertNotSame($name, $this->protectedName('file.png', token: 'fedcba9876543210fedcba9876543210'));
        $this->assertNotSame($name, $this->protectedName('file.png', secret: 'other-secret'));
    }

    public function testProtectedFilenameIsTheOwnerAndLowercaseHexOf64Characters(): void
    {
        $this->assertMatchesRegularExpression('/^u[0-9a-f]{16}-[0-9a-f]{64}$/', $this->protectedName('File.PNG'));
    }

    public function testProtectedFilenameIsHmacKeyedWithTheSecret(): void
    {
        $message = 'kunena-upload|4:file|2:42|32:' . self::TOKEN . '|3:png';
        $owner   = 'u' . substr(hash_hmac('sha256', 'kunena-upload-owner|42', self::SECRET), 0, 16);

        $this->assertSame($owner . '-' . hash_hmac('sha256', $message, self::SECRET), $this->protectedName('file.png'));
    }

    /**
     * An upload which never finishes leaves its temporary file: no limit counted those files, so one request for each new
     * file name filled the disk. The files of a user start with the same text (whatever his session), and they are counted.
     */
    public function testTheUnfinishedUploadsOfAnOwnerAreCountedAndTheOldOnesRemoved(): void
    {
        $folder = sys_get_temp_dir() . '/kunena-unfinished-' . bin2hex(random_bytes(4));
        mkdir($folder);
        $now = time();

        foreach (['uabc-1' => 0, 'uabc-2' => 10, 'uabc-old' => 7200, 'uother-1' => 0, 'guest-1' => 0] as $name => $age) {
            file_put_contents($folder . '/' . $name, 'x');
            touch($folder . '/' . $name, $now - $age);
        }

        try {
            $this->assertSame(2, KunenaUpload::unfinished($folder, 'uabc', $now), 'The two which are still written to.');
            $this->assertFileDoesNotExist($folder . '/uabc-old', 'One which was not written to for an hour is removed.');
            $this->assertFileExists($folder . '/uother-1', 'The files of another user are left alone.');
            $this->assertSame(1, KunenaUpload::unfinished($folder, 'guest', $now));
            $this->assertSame(0, KunenaUpload::unfinished($folder . '/none', 'uabc', $now));
        } finally {
            array_map(unlink(...), glob($folder . '/*') ?: []);
            rmdir($folder);
        }
    }

    public function testANewUploadIsRefusedOverTheLimitOfUnfinishedOnes(): void
    {
        $source = Files::read('src/libraries/kunena/src/Upload/KunenaUpload.php');

        $this->assertStringContainsString("if (!\$options['chunkStart'] && !is_file(\$outFile)) {", $source);
        $this->assertStringContainsString('if (self::unfinished($folder, $owner, time()) >= $limit) {', $source);
        $this->assertSame(10, KunenaUpload::MAX_UNFINISHED);
        $this->assertGreaterThan(KunenaUpload::MAX_UNFINISHED, KunenaUpload::MAX_UNFINISHED_GUESTS);
    }

    /**
     * A forbidden type as any part of a type of several parts: "php.txt" was allowed (only the last part was looked at), and a
     * file is stored as name.php.txt then.
     */
    public function testAForbiddenTypeIsRefusedAsAnyPartOfAType(): void
    {
        $upload = self::bare(KunenaUpload::class);
        $upload->addExtensions(['php.txt', 'phtml.zip', 'tar.php', 'tar.gz', 'png', 'PHP.jpg']);
        $types = array_map(strtolower(...), self::validExtensions($upload));

        $this->assertNotContains('.php.txt', $types);
        $this->assertNotContains('.phtml.zip', $types);
        $this->assertNotContains('.tar.php', $types);
        $this->assertNotContains('.php.jpg', $types);
        $this->assertContains('.tar.gz', $types);
        $this->assertContains('.png', $types);
    }

    public function testProtectedFilenameIsNoLongerMd5(): void
    {
        $old = md5('file.' . self::SECRET . '42' . self::TOKEN . '.png');

        $this->assertNotSame($old, $this->protectedName('file.png'));
    }

    public function testProtectedFilenameEncodingIsUnambiguous(): void
    {
        // Name "a|42|b" with token "c", and name "a" with token "b|42|c": joined with a plain "|" both give "a|42|b|42|c".
        $this->assertSame(implode('|', ['a|42|b', 42, 'c']), implode('|', ['a', 42, 'b|42|c']));

        $this->assertNotSame(
            $this->protectedName('a|42|b.png', token: 'c'),
            $this->protectedName('a.png', token: 'b|42|c'),
        );
    }
}
