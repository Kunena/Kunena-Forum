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

namespace Kunena\Tests\Unit\Libraries\Kunena\Factory;

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Tests\Unit\UnitTestCase;
use ReflectionProperty;

/**
 * The language files of the forum (Kunena 8.0): a file is loaded once in a request. The key of the check and the key of the
 * result were not the same, so a page parsed the language files again at every call (about nine times a page).
 *
 * The file of the component is always read, and the one of the language folder of Joomla (a language pack) goes over it: the
 * component was only read when Joomla's folder had no file, so after an update the pack of the older Kunena hid every new text
 * (a topic showed COM_KUNENA_TOPIC_NEW_REPLIES).
 */
final class KunenaFactoryLoadLanguageTest extends UnitTestCase
{
    private mixed $application = null;

    private ReflectionProperty $config;

    private ?KunenaConfig $savedConfig = null;

    protected function setUp(): void
    {
        $this->requireJoomla();

        $this->application = Factory::$application;
        $this->config      = new ReflectionProperty(KunenaConfig::class, 'instance');
        $this->savedConfig = $this->config->getValue();

        // A configuration without the English fallback: the component and the folder of Joomla for each file.
        $this->config->setValue(null, self::bare(KunenaConfig::class, ['config' => ['fallbackEnglish' => 0]]));
    }

    protected function tearDown(): void
    {
        Factory::$application = $this->application;
        $this->config->setValue(null, $this->savedConfig);
    }

    /**
     * The application of the test, with a language which counts the files it loads.
     */
    private function language(): Language
    {
        $language = $this->createMock(Language::class);

        $application = $this->createStub(CMSApplication::class);
        $application->method('getLanguage')->willReturn($language);
        Factory::$application = $application;

        return $language;
    }

    public function testAFileIsLoadedOnceInARequest(): void
    {
        // A name which no other test loads: the files which were loaded are kept for the whole request.
        $file = 'com_kunena.test_' . bin2hex(random_bytes(4));

        $this->language()->expects($this->exactly(2))->method('load')->willReturn(true);

        $this->assertTrue(KunenaFactory::loadLanguage($file, 'admin'));
        $this->assertTrue(KunenaFactory::loadLanguage($file, 'admin'));
        $this->assertTrue(KunenaFactory::loadLanguage($file, 'admin'));
    }

    public function testAFileWhichWasNotFoundIsLookedForAgain(): void
    {
        $file = 'com_kunena.test_' . bin2hex(random_bytes(4));

        // Not found in the folder of the component, nor in the language folder of Joomla: two load() for each call.
        $this->language()->expects($this->exactly(4))->method('load')->willReturn(false);

        $this->assertFalse(KunenaFactory::loadLanguage($file, 'admin'));
        $this->assertFalse(KunenaFactory::loadLanguage($file, 'admin'));
    }

    public function testThePackGoesOverTheFileOfTheComponent(): void
    {
        $file  = 'com_kunena.test_' . bin2hex(random_bytes(4));
        $calls = [];

        $this->language()->expects($this->exactly(2))->method('load')->willReturnCallback(static function (...$args) use (&$calls): true {
            $calls[] = $args;

            return true;
        });

        $this->assertTrue(KunenaFactory::loadLanguage($file, 'admin'));

        // The component first, then the pack, read again (Joomla read it before the component) so that it goes over it.
        $component = JPATH_ADMINISTRATOR . '/components/com_kunena';
        $this->assertSame([[$file, $component, null, false, true], [$file, JPATH_ADMINISTRATOR, null, true, true]], $calls);
    }

    public function testTheFileOfTheComponentIsReadAlsoWhenThereIsAPack(): void
    {
        $file  = 'com_kunena.test_' . bin2hex(random_bytes(4));
        $paths = [];

        // Only the pack of an older Kunena is found in the folder of Joomla: the file of the component is still read.
        $this->language()->expects($this->exactly(2))->method('load')->willReturnCallback(static function ($name, $path) use (&$paths): bool {
            $paths[] = $path;

            return $path === JPATH_ADMINISTRATOR;
        });

        $this->assertTrue(KunenaFactory::loadLanguage($file, 'admin'));
        $this->assertSame([JPATH_ADMINISTRATOR . '/components/com_kunena', JPATH_ADMINISTRATOR], $paths);
    }

    /**
     * The language of a mail: on an installed site the folder of the component has only English, and a language pack is in the folder of Joomla.
     * That one was not read, so a German subscriber got the mail in the language of whoever posted, or of the receiver before him.
     */
    public function testTheLanguageOfAMailIsReadFromThePackToo(): void
    {
        $shown = 'French';
        $files = [JPATH_ADMINISTRATOR . '/components/com_kunena en-GB' => 'English', JPATH_ADMINISTRATOR . ' de-DE' => 'German', JPATH_ADMINISTRATOR . ' fr-FR' => 'French'];

        $this->language()->expects($this->atLeastOnce())->method('load')->willReturnCallback(static function ($file, $folder, $tag) use (&$shown, $files): bool {
            $shown = $files["$folder $tag"] ?? $shown;

            return isset($files["$folder $tag"]);
        });

        // German, English, back to French, and a language without a pack.
        foreach (['de-DE' => 'German', 'en-GB' => 'English', 'fr-FR' => 'French', 'nl-NL' => 'English'] as $tag => $expected) {
            KunenaFactory::loadLanguageMail('com_kunena.libraries', 'admin', $tag);
            $this->assertSame($expected, $shown, $tag);
        }
    }
}
