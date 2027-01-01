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

namespace Kunena\Tests\Unit\Libraries\Kunena\Template;

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Template\KunenaTemplate;
use Kunena\Tests\Unit\UnitTestCase;
use ReflectionProperty;

/**
 * The language file of a template (kunena_tmpl_aurelia) was read from the language folder of the site alone when it was there: the
 * pack of an older Kunena hid every new text of the template. The file of Kunena is read, and the pack over it.
 */
final class KunenaTemplateLoadLanguageTest extends UnitTestCase
{
    private mixed $application = null;

    private ReflectionProperty $config;

    private ?KunenaConfig $savedConfig = null;

    protected function setUp(): void
    {
        $this->requireJoomla();

        if (!\defined('KPATH_SITE')) {
            \define('KPATH_SITE', \dirname(__DIR__, 5) . '/src/site');
        }

        $this->application = Factory::$application;
        $this->config      = new ReflectionProperty(KunenaConfig::class, 'instance');
        $this->savedConfig = $this->config->getValue();
        $this->config->setValue(null, self::bare(KunenaConfig::class, ['config' => ['fallbackEnglish' => 0]]));
    }

    protected function tearDown(): void
    {
        Factory::$application = $this->application;
        $this->config->setValue(null, $this->savedConfig);
    }

    /**
     * @param   callable  $found  Whether a file is found, from its name and folder.
     *
     * @return  array<int, array{0: string, 1: string, 2: bool}>  The files of the template which were read: name, folder, reload.
     */
    private function load(callable $found): array
    {
        $calls    = [];
        $language = $this->createStub(Language::class);
        $language->method('load')->willReturnCallback(static function ($name, $path, $lang = null, $reload = false) use (&$calls, $found) {
            if (str_starts_with($name, 'kunena_tmpl_')) {
                $calls[] = [$name, $path, $reload];
            }

            return $found($name, $path);
        });

        $application = $this->createStub(CMSApplication::class);
        $application->method('getLanguage')->willReturn($language);
        Factory::$application = $application;

        self::bare(KunenaTemplate::class, ['default' => ['aurelia']])->loadLanguage();

        return $calls;
    }

    public function testThePackGoesOverTheFileOfKunena(): void
    {
        $calls = $this->load(static fn (): true => true);

        $this->assertSame([['kunena_tmpl_aurelia', KPATH_SITE, false], ['kunena_tmpl_aurelia', JPATH_SITE, true]], $calls);
    }

    public function testTheFileOfTheTemplateFolderWhenTheComponentHasNone(): void
    {
        $calls = $this->load(static fn ($name, $path): bool => $path !== KPATH_SITE);

        $this->assertSame(
            [
                ['kunena_tmpl_aurelia', KPATH_SITE, false],
                ['kunena_tmpl_aurelia', KPATH_SITE . '/template/aurelia', false],
                ['kunena_tmpl_aurelia', JPATH_SITE, true],
            ],
            $calls,
        );
    }
}
