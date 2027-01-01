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

namespace Kunena\Tests\Unit\Plugin\Kunena\Inbox;

use Joomla\CMS\Application\SiteApplication;
use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Cache\Controller\OutputController;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\CMS\Language\Multilanguage;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\DatabaseQuery;
use Joomla\DI\Container;
use Kunena\Forum\Plugin\Kunena\Inbox\Helper\InboxAttachments;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\MockObject\Stub;
use ReflectionProperty;

/**
 * The inbox asks com_ajax in the language of the page: without it Joomla answers in the default language of a multilingual site, in which the
 * posts of the categories of another language are "no longer available".
 */
final class InboxLanguageOfThePageTest extends UnitTestCase
{
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    #[TestWith([true, 'fr-FR', '&lang=fr'])]
    #[TestWith([true, 'de-DE', ''])]
    #[TestWith([false, 'fr-FR', ''])]
    public function testTheAddressHasTheLanguageOfThePage(bool $multilingual, string $page, string $expected): void
    {
        $this->requireJoomla();

        foreach (['InboxHelper', 'InboxAttachments'] as $class) {
            require_once \dirname(__DIR__, 5) . "/src/plugins/plg_kunena_inbox/src/Helper/$class.php";
        }

        $language = $this->createStub(Language::class);
        $language->method('getTag')->willReturn($page);
        $application = self::bare(SiteApplication::class, ['name' => 'site', 'language' => $language, 'language_filter' => $multilingual]);
        Factory::$application   = $application;
        Multilanguage::$enabled = $multilingual;

        // The languages of the site, as Joomla keeps them in its cache.
        $cache = new class () extends OutputController {
            public function __construct()
            {
            }

            public function __call($name, $args)
            {
                return true;
            }

            public function get($id, $group = null)
            {
                return ['lang_code' => ['fr-FR' => (object) ['sef' => 'fr'], 'en-GB' => (object) ['sef' => 'en']]];
            }
        };
        $factory = $this->createStub(CacheControllerFactoryInterface::class);
        $factory->method('createCacheController')->willReturn($cache);

        $query = $this->createStub(DatabaseQuery::class);

        foreach (['select', 'from', 'whereIn', 'order'] as $method) {
            $query->method($method)->willReturnSelf();
        }

        $database = $this->createStub(DatabaseInterface::class);
        $database->method('createQuery')->willReturn($query);
        $database->method('quoteName')->willReturnArgument(0);
        $database->method('setQuery')->willReturnSelf();
        $database->method('loadObjectList')->willReturn([(object) ['id' => 5, 'inbox_id' => 9, 'filename' => 'a.txt', 'size' => 10]]);

        Factory::$container = (new Container())
            ->share(CacheControllerFactoryInterface::class, static fn (): Stub => $factory)
            ->share(DatabaseInterface::class, static fn (): Stub => $database);

        // The site is in the root of its domain.
        (new ReflectionProperty(Uri::class, 'root'))->setValue(null, ['prefix' => 'https://example.org', 'path' => '']);

        $url = InboxAttachments::getFiles([9])[9][0]['url'];

        $this->assertStringEndsWith("/index.php?option=com_ajax&plugin=inbox&group=kunena&format=json$expected&task=download&id=5", $url);
    }

    /**
     * The page and the live notices need a whole site: their code is read.
     */
    public function testThePageAndTheLiveNoticesUseTheSameAddress(): void
    {
        foreach (['Extension/Inbox', 'Helper/InboxToast', 'Helper/InboxAttachments'] as $file) {
            $source = Files::read("src/plugins/plg_kunena_inbox/src/$file.php");

            $this->assertStringContainsString('InboxHelper::ajaxUrl()', $source);
            $this->assertStringNotContainsString('option=com_ajax', $source);
        }
    }
}
