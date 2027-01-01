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

namespace Kunena\Tests\Unit\Libraries\Kunena\Cache;

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Cache\Controller\OutputController;
use Joomla\CMS\Document\Feed\FeedItem;
use Joomla\CMS\Document\FeedDocument;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\CMS\Uri\Uri;
use Joomla\DI\Container;
use Joomla\Input\Input;
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Cache\KunenaFeedCache;
use Kunena\Forum\Libraries\Cache\KunenaLayoutCache;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Forum\Libraries\Template\KunenaTemplate;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\Stub;
use ReflectionClass;
use ReflectionProperty;

/**
 * The option "Caching Interval" of the RSS feeds did nothing: a cache was made and never used, and each request of a feed rendered
 * the text of all its posts again. The items are kept for that time, as long as what they are made of is the same.
 */
final class KunenaFeedCacheTest extends UnitTestCase
{
    private array $saved = [];

    private array $options = [];

    private int $built = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requireJoomla();

        $this->saved = [
            'application' => Factory::$application,
            'container'   => Factory::$container,
            'config'      => (new ReflectionProperty(KunenaConfig::class, 'instance'))->getValue(),
            'templates'   => (new ReflectionProperty(KunenaTemplate::class, '_instances'))->getValue(),
            'root'        => (new ReflectionProperty(Uri::class, 'root'))->getValue(),
        ];
        (new ReflectionProperty(Uri::class, 'root'))->setValue(null, ['prefix' => 'https://myforum.org', 'path' => '']);

        // Loading KunenaRoute runs its initialize(), which stops at once for an application of the command line.
        $cli = $this->createStub(CMSApplication::class);
        $cli->method('isClient')->willReturn(true);
        Factory::$application = $cli;
        (new ReflectionProperty(KunenaConfig::class, 'instance'))->setValue(null, self::bare(KunenaConfig::class));
        class_exists(KunenaRoute::class);

        $template = self::bare(KunenaTemplate::class, ['name' => 'agora', 'params' => new Registry()]);
        (new ReflectionProperty(KunenaTemplate::class, '_instances'))->setValue(null, ['agora' => $template, '' => $template]);

        $language = $this->createStub(Language::class);
        $language->method('getTag')->willReturn('en-GB');
        $application = $this->createStub(CMSApplication::class);
        $application->method('getLanguage')->willReturn($language);
        $application->method('getTemplate')->willReturn('cassiopeia');
        $application->method('getInput')->willReturn(new Input([]));
        Factory::$application = $application;

        // A cache in the memory, which keeps the items as text (as the cache of Joomla does).
        $cache = new class () extends OutputController {
            private array $items = [];

            public function __construct()
            {
            }

            public function get($id, $group = null)
            {
                return isset($this->items[$id]) ? unserialize($this->items[$id]) : false;
            }

            public function store($data, $id, $group = null, $wrkarounds = true)
            {
                $this->items[$id] = serialize($data);

                return true;
            }
        };

        $factory = $this->createStub(CacheControllerFactoryInterface::class);
        $factory->method('createCacheController')->willReturnCallback(function ($type, $options) use ($cache): object {
            $this->options = $options;

            return $cache;
        });

        $container = new Container();
        $container->share(CacheControllerFactoryInterface::class, static fn (): Stub => $factory);
        Factory::$container = $container;

        $this->configure();
    }

    protected function tearDown(): void
    {
        if ($this->saved) {
            Factory::$application = $this->saved['application'];
            Factory::$container   = $this->saved['container'];
            (new ReflectionProperty(KunenaConfig::class, 'instance'))->setValue(null, $this->saved['config']);
            (new ReflectionProperty(KunenaTemplate::class, '_instances'))->setValue(null, $this->saved['templates']);
            (new ReflectionProperty(Uri::class, 'root'))->setValue(null, $this->saved['root']);
        }

        parent::tearDown();
    }

    /**
     * @param   array<string, string>  $values
     */
    private function configure(array $values = []): void
    {
        $config = self::bare(KunenaConfig::class, ['config' => $values + [
            'cache'            => '1',
            'rssCache'         => '900',
            'template'         => 'agora',
            'rssWordCount'     => '0',
            'rssAllowHtml'     => '1',
            'rssAuthorInTitle' => '1',
            'rssAuthorFormat'  => 'name',
            'rssType'          => 'topic',
        ]]);
        (new ReflectionProperty(KunenaConfig::class, 'instance'))->setValue(null, $config);
    }

    /**
     * A feed with one item, whose text is $text.
     */
    private function feed(string $text): FeedDocument
    {
        $document       = (new ReflectionClass(FeedDocument::class))->newInstanceWithoutConstructor();
        $document->link = '/forum';

        KunenaFeedCache::items($document, ['posts', [[1, $text]]], function () use ($document, $text): void {
            $this->built++;
            $item              = new FeedItem();
            $item->title       = 'Post 1';
            $item->description = $text;
            $item->date        = '2026-12-18 10:00:00';
            $document->addItem($item);
        });

        return $document;
    }

    public function testTheItemsAreMadeOnceAndAreTheSame(): void
    {
        $first  = $this->feed('Hello');
        $second = $this->feed('Hello');

        $this->assertSame(1, $this->built);
        $this->assertCount(1, $second->items);
        $this->assertEquals($first->items, $second->items);
        $this->assertSame('/forum', $second->items[0]->source);
    }

    public function testAnotherTextIsNeverTheOldCopy(): void
    {
        $this->feed('The secret');

        $this->assertSame('Moderated', $this->feed('Moderated')->items[0]->description);
        $this->assertSame(2, $this->built);
    }

    public function testAnotherSettingOfTheFeedIsNotTheOldCopy(): void
    {
        $this->feed('Hello');
        $this->configure(['rssWordCount' => '10']);
        $this->feed('Hello');

        $this->assertSame(2, $this->built);
    }

    /**
     * The minutes of the option (stored in seconds), in the group which every change of the forum empties.
     */
    public function testTheTimeIsTheOneOfTheOption(): void
    {
        $this->feed('Hello');

        $this->assertSame(15, $this->options['lifetime']);
        $this->assertTrue($this->options['caching']);
        $this->assertSame(KunenaLayoutCache::GROUP, $this->options['defaultgroup']);
    }

    public static function off(): array
    {
        return ['the interval is 0' => [['rssCache' => '0']], 'the caching of Kunena is off' => [['cache' => '0']]];
    }

    #[DataProvider('off')]
    public function testSwitchedOff(array $config): void
    {
        $this->configure($config);
        $this->feed('Hello');

        $this->assertCount(1, $this->feed('Hello')->items);
        $this->assertSame(2, $this->built);
        $this->assertSame([], $this->options);
    }

    public static function feeds(): array
    {
        return ['category' => ['Category/Feed/CategoryDisplay.php'], 'topics' => ['Topics/Feed/TopicsDisplay.php']];
    }

    #[DataProvider('feeds')]
    public function testTheFeedsUseIt(string $file): void
    {
        $source = Files::read('src/site/src/Controller/Application/' . $file);

        $this->assertStringContainsString('KunenaFeedCache::items(', $source);
        $this->assertStringNotContainsString('createCacheController', $source);
    }
}
