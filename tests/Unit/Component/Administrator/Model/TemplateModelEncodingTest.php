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

namespace Kunena\Tests\Unit\Component\Administrator\Model;

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Factory;
use Kunena\Forum\Administrator\Model\TemplateModel;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use ReflectionClass;

/**
 * A style file which is not saved as UTF-8 opens with its text in the editor of the backend: the field was empty, and saving it emptied
 * the file.
 */
final class TemplateModelEncodingTest extends UnitTestCase
{
    public function testAFileWhichIsNotUtf8HasItsText(): void
    {
        $this->requireJoomla();
        \defined('KPATH_MEDIA') || \define('KPATH_MEDIA', Files::path('src/media/kunena'));

        // The model adds the name to its folder: a way from there to the file of the test.
        $file   = str_replace('\\', '/', __DIR__) . '/encoding-' . getmypid() . '.css';
        $folder = str_replace('\\', '/', KPATH_MEDIA . '/core/css');

        if (!is_dir($folder) || strtolower($folder[0]) !== strtolower($file[0])) {
            $this->markTestSkipped('The media folder is not there, or on another drive.');
        }

        file_put_contents($file, "/* caf\xE9 */ a > b {}");

        $application = $this->createStub(CMSApplication::class);
        $application->method('getUserState')->willReturn(str_repeat('../', substr_count($folder, '/')) . preg_replace('~^([A-Za-z]:)?/~', '', $file));
        $saved                = Factory::$application;
        Factory::$application = $application;

        try {
            $text = (new ReflectionClass(TemplateModel::class))->newInstanceWithoutConstructor()->getFileContentParsed();
        } finally {
            Factory::$application = $saved;
            unlink($file);
        }

        $this->assertSame('/* café */ a &gt; b {}', $text);
    }
}
