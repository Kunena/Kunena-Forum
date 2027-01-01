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

namespace Kunena\Tests\Unit\Libraries\Kunena\Attachment;

use InvalidArgumentException;
use Kunena\Forum\Libraries\Attachment\KunenaAttachment;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Tests\Unit\UnitTestCase;
use ReflectionClass;
use ReflectionProperty;
use RuntimeException;
use Throwable;

/**
 * An upload which ends at the name of a file which is there already (two photos named image.jpg uploaded together, as the photos of
 * an iPhone are) is refused without deleting that file: the attachment which was not saved had the name of the other one, and its
 * destructor deleted the file of the other attachment (which stayed in the post without its file).
 */
final class KunenaAttachmentSaveFileExistsTest extends UnitTestCase
{
    private const string FOLDER = 'media/kunena/attachments/99999999';

    private mixed $config = null;

    private string $source = '';

    protected function setUp(): void
    {
        $this->requireJoomla();

        if (!is_dir(JPATH_ROOT . '/' . self::FOLDER)) {
            mkdir(JPATH_ROOT . '/' . self::FOLDER, 0755, true);
        }

        // The file of the attachment which was saved first.
        file_put_contents(JPATH_ROOT . '/' . self::FOLDER . '/image.jpg', 'the first photo');

        $this->source = tempnam(sys_get_temp_dir(), 'kunena-upload-');
        file_put_contents($this->source, 'the second photo');

        $instance     = new ReflectionProperty(KunenaConfig::class, 'instance');
        $this->config = $instance->getValue();
        $instance->setValue(null, self::bare(KunenaConfig::class, ['config' => ['attachmentProtection' => 0]]));
    }

    protected function tearDown(): void
    {
        if ($this->source !== '') {
            (new ReflectionProperty(KunenaConfig::class, 'instance'))->setValue(null, $this->config);
            @unlink($this->source);
            array_map(unlink(...), glob(JPATH_ROOT . '/' . self::FOLDER . '/*') ?: []);
            @rmdir(JPATH_ROOT . '/' . self::FOLDER);
        }

        parent::tearDown();
    }

    public function testTheFileOfTheOtherAttachmentStays(): void
    {
        $attachment                = (new ReflectionClass(KunenaAttachment::class))->newInstanceWithoutConstructor();
        $attachment->userid        = 99999999;
        $attachment->folder        = self::FOLDER;
        $attachment->filename      = 'image.jpg';
        $attachment->filename_real = 'IMG_0001.jpg';

        try {
            $attachment->saveFile($this->source, 'image', 'jpg');
            $this->fail('The upload is refused: the name is taken.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('already exists', $e->getMessage());
        }

        // The attachment which was not saved goes away (its destructor removes its own file).
        unset($attachment);
        gc_collect_cycles();

        $this->assertFileExists(JPATH_ROOT . '/' . self::FOLDER . '/image.jpg', 'The file of the other attachment stays.');
    }

    /**
     * A picture named "0.jpg": PHP takes "0" for empty, and the upload was refused as one without a name.
     */
    public function testAFileNamedZeroHasAName(): void
    {
        $attachment                = (new ReflectionClass(KunenaAttachment::class))->newInstanceWithoutConstructor();
        $attachment->userid        = 99999999;
        $attachment->folder        = self::FOLDER;
        $attachment->filename_real = '0.jpg';

        try {
            $attachment->saveFile($this->source, '0', 'jpg');
        } catch (InvalidArgumentException $e) {
            $this->fail($e->getMessage());
        } catch (Throwable) {
            // The row is not stored: the test has no database.
        }

        $this->assertMatchesRegularExpression('/^\w+\.jpg$/', (string) $attachment->filename);
    }
}
