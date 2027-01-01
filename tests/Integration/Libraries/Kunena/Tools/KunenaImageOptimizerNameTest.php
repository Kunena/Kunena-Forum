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

namespace Kunena\Tests\Integration\Libraries\Kunena\Tools;

use Joomla\CMS\Factory;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseInterface;
use Joomla\DI\Container;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Tools\KunenaImageOptimizer;
use Kunena\Tests\Integration\DBTestHelper;
use Kunena\Tests\Integration\DBTestInterface;
use Kunena\Tests\Integration\DBTestTrait;
use Kunena\Tests\Integration\IntegrationTestCase;
use ReflectionClass;
use ReflectionProperty;

/**
 * The tool "Optimize images" saves an image as WebP under the name with the extension .webp: when an attachment of the same
 * folder had that name already, its file was replaced by the other picture (and deleting one of the two attachments later
 * deleted the file of both).
 */
final class KunenaImageOptimizerNameTest extends IntegrationTestCase implements DBTestInterface
{
    use DBTestTrait;

    private array $saved = [];

    /**
     * The folder of the test, below the folder tmp of the site (removed after the test).
     */
    private string $folder = '';

    protected function setUp(): void
    {
        parent::setUp();

        if (!\defined('JPATH_ROOT') || !\function_exists('imagewebp')) {
            $this->markTestSkipped('The framework of Joomla with GD and WebP is needed.');
        }

        $driver    = $this->getDBDriver();
        $container = new Container();
        $container->share('DatabaseDriver', static fn (): DatabaseDriver => $driver);
        $container->share(DatabaseInterface::class, static fn (): DatabaseDriver => $driver);
        $config = (new ReflectionClass(KunenaConfig::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty(KunenaConfig::class, 'config'))->setValue($config, ['imageWidth' => 100, 'imageHeight' => 100]);

        $this->saved = [
            'container' => Factory::$container,
            'config'    => $this->replace(KunenaConfig::class, 'instance', $config),
        ];
        Factory::$container = $container;

        $this->folder = 'tmp/kd-optimizer-test-' . bin2hex(random_bytes(4));
        mkdir(JPATH_ROOT . '/' . $this->folder, 0755, true);

        // A wide photo (a candidate: wider than 100), and a small picture of another attachment which has the WebP name already.
        $this->image(JPATH_ROOT . '/' . $this->folder . '/holiday.png', 400, 300, [200, 30, 30], 'png');
        $this->image(JPATH_ROOT . '/' . $this->folder . '/holiday.webp', 50, 50, [30, 30, 200], 'webp');

        $this->insertRows('#__kunena_attachments', [
            ['id' => 1, 'mesid' => 10, 'userid' => 42, 'folder' => $this->folder, 'filetype' => 'image/png', 'filename' => 'holiday.png', 'filename_real' => 'holiday.png', 'size' => (int) filesize(JPATH_ROOT . '/' . $this->folder . '/holiday.png'), 'hash' => ''],
            ['id' => 2, 'mesid' => 11, 'userid' => 42, 'folder' => $this->folder, 'filetype' => 'image/webp', 'filename' => 'holiday.webp', 'filename_real' => 'holiday.webp', 'size' => (int) filesize(JPATH_ROOT . '/' . $this->folder . '/holiday.webp'), 'hash' => ''],
        ]);
    }

    protected function tearDown(): void
    {
        if ($this->saved) {
            Factory::$container = $this->saved['container'];
            $this->replace(KunenaConfig::class, 'instance', $this->saved['config']);
        }

        if ($this->folder !== '' && is_dir(JPATH_ROOT . '/' . $this->folder)) {
            foreach (glob(JPATH_ROOT . '/' . $this->folder . '/{,.}*', GLOB_BRACE) ?: [] as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }

            rmdir(JPATH_ROOT . '/' . $this->folder);
        }

        parent::tearDown();
    }

    /**
     * An image of one colour with noise (so that it is heavy enough to be smaller as WebP).
     *
     * @param   int[]  $rgb
     */
    private function image(string $path, int $width, int $height, array $rgb, string $type): void
    {
        $image = imagecreatetruecolor($width, $height);

        for ($x = 0; $x < $width; $x++) {
            for ($y = 0; $y < $height; $y++) {
                imagesetpixel($image, $x, $y, imagecolorallocate($image, ($rgb[0] + mt_rand(0, 40)) % 256, ($rgb[1] + mt_rand(0, 40)) % 256, ($rgb[2] + mt_rand(0, 40)) % 256));
            }
        }

        $type === 'png' ? imagepng($image, $path) : imagewebp($image, $path);
    }

    private function replace(string $class, string $name, mixed $value): mixed
    {
        $property = new ReflectionProperty($class, $name);
        $old      = $property->getValue();
        $property->setValue(null, $value);

        return $old;
    }

    /**
     * Only the 500 heaviest images were looked at: when none of them could be made smaller, those behind them were never reached.
     */
    public function testAnImageBehindTheHeaviestOnesIsReached(): void
    {
        $this->insertRows('#__kunena_attachments', array_map(fn (int $id): array => [
            'id' => $id, 'mesid' => 12, 'userid' => 42, 'folder' => $this->folder, 'filetype' => 'image/png', 'filename' => "gone$id.png", 'filename_real' => '', 'size' => 99000000, 'hash' => '',
        ], range(1001, 1500)));

        $this->assertSame([1], array_map(intval(...), array_column(KunenaImageOptimizer::findOnSite()['items'], 'id')));
        $this->assertSame([1], array_map(intval(...), array_column(KunenaImageOptimizer::findOnSite(range(1001, 1500))['items'], 'id')));
        $this->assertSame(1, KunenaImageOptimizer::optimizeOnSite([1], false)['done']);
    }

    public function testTheWebpOfAnImageDoesNotReplaceTheFileOfAnotherAttachment(): void
    {
        $other = md5_file(JPATH_ROOT . '/' . $this->folder . '/holiday.webp');

        $result = KunenaImageOptimizer::optimizeOnSite([1], true);

        $this->assertSame(1, $result['done']);

        $rows = array_column($this->fetchAll('SELECT id, filename FROM #__kunena_attachments ORDER BY id'), 'filename', 'id');

        // The optimized image has a name of its own, the other attachment keeps its file.
        $this->assertSame('holiday-1.webp', $rows[1]);
        $this->assertSame('holiday.webp', $rows[2]);
        $this->assertSame($other, md5_file(JPATH_ROOT . '/' . $this->folder . '/holiday.webp'));
        $this->assertFileExists(JPATH_ROOT . '/' . $this->folder . '/holiday-1.webp');
        $this->assertFileDoesNotExist(JPATH_ROOT . '/' . $this->folder . '/holiday.png');
    }

    /**
     * A photo taken upright (the camera stores it lying, with its orientation) is made as large as the limits allow: the size was
     * worked out for the lying picture and the upright one put into it, so it was smaller than the limits (75 x 56 for 100 x 100).
     */
    public function testAnUprightPhotoIsAsLargeAsTheLimits(): void
    {
        if (!\function_exists('exif_read_data')) {
            $this->markTestSkipped('PHP has no exif.');
        }

        $path  = JPATH_ROOT . '/' . $this->folder . '/upright.jpg';
        $image = imagecreatetruecolor(400, 300);
        imagefilledrectangle($image, 0, 0, 200, 150, imagecolorallocate($image, 200, 30, 30));
        ob_start();
        imagejpeg($image, null, 95);
        $jpeg = (string) ob_get_clean();

        // An EXIF block with one entry: Orientation (0x0112) = 6, turned a quarter.
        $tiff = "II*\0" . pack('V', 8) . pack('v', 1) . pack('vvVV', 0x0112, 3, 1, 6) . pack('V', 0);
        $exif = "Exif\0\0" . $tiff;
        file_put_contents($path, substr($jpeg, 0, 2) . "\xFF\xE1" . pack('n', \strlen($exif) + 2) . $exif . substr($jpeg, 2));
        $this->assertSame(6, exif_read_data($path)['Orientation'] ?? null);

        $this->insertRow('#__kunena_attachments', [
            'id' => 4, 'mesid' => 13, 'userid' => 42, 'folder' => $this->folder, 'filetype' => 'image/jpeg', 'filename' => 'upright.jpg',
            'filename_real' => 'upright.jpg', 'size' => (int) filesize($path), 'hash' => '',
        ]);

        $this->assertSame(1, KunenaImageOptimizer::optimizeOnSite([4], false)['done']);
        $this->assertSame([75, 100], \array_slice(getimagesize($path), 0, 2));
    }

    /**
     * The copies of an image which gets a new name (its WebP) go with the old file: the thumbnail and the raw copy kept the old name,
     * so the thumbnail was not found any more (the full image was shown instead) and the raw copy stayed at its address.
     */
    public function testTheCopiesOfARenamedImageAreDeleted(): void
    {
        $base   = JPATH_ROOT . '/' . $this->folder;
        $copies = [$base . '/thumb/holiday.png', $base . '/raw/holiday.png'];

        try {
            foreach ($copies as $copy) {
                mkdir(\dirname($copy), 0755, true);
                copy($base . '/holiday.png', $copy);
            }

            $this->assertSame(1, KunenaImageOptimizer::optimizeOnSite([1], true)['done']);

            foreach ($copies as $copy) {
                $this->assertFileDoesNotExist($copy);
            }
        } finally {
            foreach ($copies as $copy) {
                if (is_file($copy)) {
                    unlink($copy);
                }

                if (is_dir(\dirname($copy))) {
                    rmdir(\dirname($copy));
                }
            }
        }
    }

    /**
     * An update of the row which fails keeps the old file: the name of the WebP is one character longer (".webp"), a name of 190
     * characters does not fit in the column, and the error came after the old file was deleted (the row named a file which was gone,
     * and the run stopped with an error).
     */
    public function testAFailedUpdateKeepsTheOldFile(): void
    {
        $name = str_repeat('a', 186) . '.png';
        $this->image(JPATH_ROOT . '/' . $this->folder . '/' . $name, 400, 300, [30, 200, 30], 'png');
        $this->insertRow('#__kunena_attachments', [
            'id' => 3, 'mesid' => 12, 'userid' => 42, 'folder' => $this->folder, 'filetype' => 'image/png', 'filename' => $name, 'filename_real' => 'short.png',
            'size' => (int) filesize(JPATH_ROOT . '/' . $this->folder . '/' . $name), 'hash' => '',
        ]);

        // The column of a site (create_tables.utf8.sql; the schema of the tests has 255) and the strict mode of a site of Joomla (the
        // tests run without it): a value too long for its column is an error.
        $this->getDBDriver()->setQuery('ALTER TABLE #__kunena_attachments MODIFY filename varchar(190) NOT NULL')->execute();
        $this->getDBDriver()->setQuery("SET SESSION sql_mode = 'STRICT_TRANS_TABLES'")->execute();

        try {
            $result = KunenaImageOptimizer::optimizeOnSite([3], true);
        } finally {
            $this->getDBDriver()->setQuery("SET SESSION sql_mode = '" . DBTestHelper::SQL_MODE . "'")->execute();
            $this->getDBDriver()->setQuery('ALTER TABLE #__kunena_attachments MODIFY filename varchar(255) NOT NULL')->execute();
        }

        $this->assertSame(['done' => 0, 'failed' => 1], array_intersect_key($result, ['done' => 0, 'failed' => 0]));
        $this->assertSame($name, $this->fetchAll('SELECT filename FROM #__kunena_attachments WHERE id = 3')[0]['filename']);
        $this->assertFileExists(JPATH_ROOT . '/' . $this->folder . '/' . $name);
        $this->assertFileDoesNotExist(JPATH_ROOT . '/' . $this->folder . '/' . str_repeat('a', 186) . '.webp');
    }

    /**
     * A limit of 0 is no limit, as in the upload: every image was made 100 pixels wide, over its original.
     */
    public function testWithoutALimitTheImageKeepsItsSize(): void
    {
        foreach ([[0, 0, [400, 300]], [200, 0, [200, 150]], [0, 150, [200, 150]]] as [$width, $height, $expected]) {
            (new ReflectionProperty(KunenaConfig::class, 'config'))->setValue(KunenaConfig::getInstance(), ['imageWidth' => $width, 'imageHeight' => $height]);
            $this->image(JPATH_ROOT . '/' . $this->folder . '/holiday.png', 400, 300, [200, 30, 30], 'png');
            KunenaImageOptimizer::optimizeOnSite([1], false);

            $this->assertSame($expected, \array_slice(getimagesize(JPATH_ROOT . '/' . $this->folder . '/holiday.png'), 0, 2));
        }
    }

    /**
     * Only the first picture of an animated PNG was left, and the original was gone.
     */
    public function testAnAnimatedImageIsLeftAsItIs(): void
    {
        $path = JPATH_ROOT . '/' . $this->folder . '/holiday.png';
        $png  = (string) file_get_contents($path);
        $data = 'acTL' . pack('NN', 2, 0);
        // After the header (8 bytes and the IHDR of 25): the part which says that the PNG is animated.
        $animated = substr($png, 0, 33) . pack('N', 8) . $data . pack('N', crc32($data)) . substr($png, 33);
        file_put_contents($path, $animated);

        $this->assertSame([], KunenaImageOptimizer::findOnSite()['items']);
        KunenaImageOptimizer::optimizeOnSite([1], false);
        clearstatcache();
        $this->assertSame(md5($animated), is_file($path) ? md5_file($path) : '');
    }

    /**
     * The file of an anonymous message has a random name without an extension: "<name>-1" was shown to the readers, not its real name.
     */
    public function testAFileWithARandomNameGetsAnotherRandomName(): void
    {
        $name = str_repeat('ab', 16);
        rename(JPATH_ROOT . '/' . $this->folder . '/holiday.png', JPATH_ROOT . '/' . $this->folder . '/' . $name);
        $this->getDBDriver()->setQuery("UPDATE #__kunena_attachments SET filename = '$name' WHERE id = 1")->execute();

        $this->assertSame(1, KunenaImageOptimizer::optimizeOnSite([1], true)['done']);

        $row = $this->fetchAll('SELECT filename, filename_real FROM #__kunena_attachments WHERE id = 1')[0];
        $this->assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $row['filename']);
        $this->assertNotSame($name, $row['filename']);
        $this->assertSame('holiday.webp', $row['filename_real']);
        $this->assertFileExists(JPATH_ROOT . '/' . $this->folder . '/' . $row['filename']);
    }

    /**
     * A picture with more pixels than fit in the memory is counted as failed: PHP ended with a fatal error.
     */
    public function testAPictureWhichDoesNotFitInTheMemoryIsLeft(): void
    {
        // The header of a PNG of 30000 x 30000 pixels (without its pixels): GD would ask for 3.6 GB.
        $chunk = 'IHDR' . pack('NNCCCCC', 30000, 30000, 8, 6, 0, 0, 0);
        $file  = JPATH_ROOT . '/' . $this->folder . '/holiday.png';
        file_put_contents($file, "\x89PNG\r\n\x1a\n" . pack('N', 13) . $chunk . pack('N', crc32($chunk)) . str_repeat("\0", 100));
        $source = (string) file_get_contents(\dirname(__DIR__, 5) . '/src/libraries/kunena/src/Tools/KunenaImageOptimizer.php');

        $this->assertSame(1, KunenaImageOptimizer::optimizeOnSite([1], false)['failed']);
        $this->assertLessThan(strpos($source, 'new KunenaImage('), (int) strpos($source, 'KunenaImage::canDecode(') ?: PHP_INT_MAX);
    }

    /**
     * An old post names its image, without the number of the attachment: with the name of the WebP the post showed only the name.
     */
    public function testAnImageWhichItsMessageNamesKeepsItsName(): void
    {
        foreach (['Look: [attachment]holiday.png[/attachment]', '[img]https://example.org/' . $this->folder . '/holiday.png[/img]'] as $text) {
            $this->getDBDriver()->setQuery('DELETE FROM #__kunena_messages_text')->execute();
            $this->insertRow('#__kunena_messages_text', ['mesid' => 10, 'message' => $text]);
            $this->image(JPATH_ROOT . '/' . $this->folder . '/holiday.png', 400, 300, [200, 30, 30], 'png');

            $this->assertSame(1, KunenaImageOptimizer::optimizeOnSite([1], true)['done']);
            $this->assertSame('holiday.png', $this->fetchAll('SELECT filename FROM #__kunena_attachments WHERE id = 1')[0]['filename']);
        }
    }
    /**
     * An image which does not get smaller was the first one of every run: twenty of them, and the images behind them were never reached.
     */
    public function testAnImageWhichStaysAsItIsComesLastTheNextTime(): void
    {
        (new ReflectionProperty(KunenaConfig::class, 'config'))->setValue(KunenaConfig::getInstance(), ['imageWidth' => 0, 'imageHeight' => 0]);
        $files = [];

        foreach ([5 => 700, 6 => 600] as $id => $width) {
            $path  = JPATH_ROOT . '/' . $this->folder . '/heavy' . $id . '.png';
            $image = imagecreatetruecolor($width, 400);

            for ($x = 0; $x < $width; $x++) {
                for ($y = 0; $y < 400; $y++) {
                    imagesetpixel($image, $x, $y, mt_rand(0, 0xffffff));
                }
            }

            imagepng($image, $path, 9);
            $files[] = ['id' => $id, 'mesid' => 20, 'userid' => 42, 'folder' => $this->folder, 'filetype' => 'image/png', 'filename' => "heavy$id.png", 'filename_real' => "heavy$id.png", 'size' => (int) filesize($path), 'hash' => ''];
        }

        $this->insertRows('#__kunena_attachments', $files);
        $this->assertSame([5, 6], array_map(intval(...), array_column(KunenaImageOptimizer::findOnSite()['items'], 'id')));

        $result = KunenaImageOptimizer::optimizeOnSite([5], false);
        $this->assertSame(1, $result['kept']);
        $this->assertSame([6, 5], array_map(intval(...), array_column(KunenaImageOptimizer::findOnSite($result['tried'] ?? [])['items'], 'id')));
    }

    /**
     * A photo which was optimized is done: each run saved it again for a few bytes, with a little less quality, and the images behind it had no turn.
     */
    public function testAnOptimizedPhotoIsNotSavedAgain(): void
    {
        (new ReflectionProperty(KunenaConfig::class, 'config'))->setValue(KunenaConfig::getInstance(), ['imageWidth' => 2000, 'imageHeight' => 2000]);

        $path  = JPATH_ROOT . '/' . $this->folder . '/heavy.jpg';
        $image = imagecreatetruecolor(700, 700);
        mt_srand(1);

        for ($x = 0; $x < 700; $x++) {
            for ($y = 0; $y < 700; $y++) {
                imagesetpixel($image, $x, $y, mt_rand(0, 0xFFFFFF));
            }
        }

        // The quality of the tool is 82; saved again the photo loses the bytes after its end: two percent.
        for ($run = 0; $run < 4; $run++) {
            imagejpeg($image, $path, 82);
            $image = imagecreatefromjpeg($path);
        }

        file_put_contents($path, str_repeat("\0", (int) (filesize($path) * 0.02)), FILE_APPEND);
        clearstatcache();
        $size = (int) filesize($path);
        $this->assertGreaterThan(KunenaImageOptimizer::HEAVY, $size);
        $this->insertRow('#__kunena_attachments', [
            'id' => 5, 'mesid' => 14, 'userid' => 42, 'folder' => $this->folder, 'filetype' => 'image/jpeg', 'filename' => 'heavy.jpg',
            'filename_real' => 'heavy.jpg', 'size' => $size, 'hash' => '',
        ]);

        $result = KunenaImageOptimizer::optimizeOnSite([5], false);
        clearstatcache();

        $this->assertSame([0, 1, [5]], [$result['done'], $result['kept'], $result['tried']]);
        $this->assertSame($size, (int) filesize($path));
    }
    /**
     * Another attachment has the same file (old upgrades): it keeps it.
     */
    public function testTheFileOfTwoAttachmentsStaysForTheOther(): void
    {
        $this->insertRow('#__kunena_attachments', ['id' => 5, 'mesid' => 12, 'userid' => 42, 'folder' => $this->folder, 'filetype' => 'image/png', 'filename' => 'holiday.png', 'filename_real' => 'holiday.png', 'size' => 1, 'hash' => '']);

        $this->assertSame(1, KunenaImageOptimizer::optimizeOnSite([1], true)['done']);
        $this->assertFileExists(JPATH_ROOT . '/' . $this->folder . '/holiday.png');
    }

    /**
     * An image whose address is in another text of the forum keeps its name: as WebP its old file was deleted, and the other post, the
     * signature or the announcement showed a broken image for good. It is made smaller all the same.
     */
    public function testAnImageWhichAnotherTextShowsKeepsItsName(): void
    {
        $path   = JPATH_ROOT . '/' . $this->folder . '/holiday.png';
        $size   = filesize($path);
        $places = [
            ['#__kunena_messages_text', ['mesid' => 99, 'message' => 'Look: [img]https://forum.test/' . $this->folder . '/holiday.png[/img]']],
            ['#__kunena_messages_text', ['mesid' => 98, 'message' => 'Small: [img]https://forum.test/' . $this->folder . '/thumb/holiday.png[/img]']],
            ['#__kunena_users', ['userid' => 77, 'signature' => '[img]/' . $this->folder . '/holiday.png[/img]']],
        ];

        foreach ($places as [$table, $row]) {
            $this->getDBDriver()->setQuery('DELETE FROM #__kunena_messages_text')->execute();
            $this->image($path, 400, 300, [200, 30, 30], 'png');
            clearstatcache();
            $this->insertRow($table, $row);

            $this->assertSame(1, KunenaImageOptimizer::optimizeOnSite([1], true)['done'], $table);
            clearstatcache();
            $this->assertSame('holiday.png', $this->fetchAll('SELECT filename FROM #__kunena_attachments WHERE id = 1')[0]['filename'], $table);
            $this->assertFileExists($path);
            $this->assertLessThan($size, filesize($path));
        }
    }
}
