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

namespace Kunena\Tests\Unit\Libraries\Kunena\Language;

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Cache\Controller\OutputController;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\CMS\Language\Multilanguage;
use Joomla\DI\Container;
use Joomla\Input\Input;
use Kunena\Forum\Libraries\Language\KunenaMultilanguage;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\MockObject\Stub;
use stdClass;

/**
 * The language whose topics the page lists, which the numbers of the categories follow. An address with a list of languages (flang[]=x) gave
 * an error page wherever a module of the site shows the numbers of the forum.
 */
final class KunenaMultilanguageListedTest extends UnitTestCase
{
    /**
     * In a process of its own: Joomla and Kunena keep whether the site is multilingual, and its languages, for the whole process.
     */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testTheLanguageOfTheFilterOrOfThePage(): void
    {
        $this->requireJoomla();

        $languages = array_map(static fn (string $code): stdClass => (object) ['lang_code' => $code, 'title' => $code, 'published' => 1, 'ordering' => 1], ['en-GB', 'nl-NL']);
        $cache     = new class ($languages) extends OutputController {
            public function __construct(private readonly array $languages)
            {
            }

            public function contains($id, $group = null)
            {
                return true;
            }

            public function get($id, $group = null)
            {
                return $this->languages;
            }
        };
        $caches = $this->createStub(CacheControllerFactoryInterface::class);
        $caches->method('createCacheController')->willReturn($cache);
        Factory::$container = new Container();
        Factory::$container->share(CacheControllerFactoryInterface::class, static fn (): Stub => $caches);

        $language = $this->createStub(Language::class);
        $language->method('getTag')->willReturn('nl-NL');
        $input = new Input([]);
        $app   = $this->createStub(CMSApplication::class);
        $app->method('isClient')->willReturn(true);
        $app->method('getLanguage')->willReturn($language);
        $app->method('getInput')->willReturn($input);
        Factory::$application   = $app;
        Multilanguage::$enabled = true;

        foreach (['all' => 'all', 'en-GB' => 'en-GB', '' => 'nl-NL', 'xx' => 'nl-NL'] as $choice => $expected) {
            $input->set('flang', $choice);
            $this->assertSame($expected, KunenaMultilanguage::getListed(), $choice);
        }

        foreach ([['x'], ['a' => ['b' => 'x']]] as $list) {
            $input->set('flang', $list);
            $this->assertSame('nl-NL', KunenaMultilanguage::getListed());
        }
    }
}
