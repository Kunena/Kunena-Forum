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

namespace Kunena\Tests\Unit\Libraries\Kunena\Html;

use Joomla\CMS\Cache\Cache;
use Joomla\CMS\Cache\CacheController;
use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Uri\Uri;
use Joomla\DI\Container;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Html\KunenaLinkPreview;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\MockObject\Stub;
use ReflectionClass;
use ReflectionProperty;

/**
 * A page which is being read counts as failed until it is read: the headers of another site are read without a limit of the whole
 * time (the timeout of PHP is the wait for each part), so a site which sends them a byte at a time held the request, and the card
 * was stored only after it. Each visitor of the topic waited for the same site again; with the failed card stored first, the
 * others get no card at once.
 */
final class KunenaLinkPreviewFailedFirstTest extends UnitTestCase
{
    private array $saved = [];

    /**
     * The values stored in the cache, in their order.
     */
    private array $stored = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->requireJoomla();

        $cache = $this->createStub(Cache::class);
        $cache->method('get')->willReturn(false);
        $cache->method('store')->willReturnCallback(function ($data): true {
            $this->stored[] = json_decode((string) $data, true);

            return true;
        });

        $controller        = $this->createStub(CacheController::class);
        $controller->cache = $cache;

        $factory = $this->createStub(CacheControllerFactoryInterface::class);
        $factory->method('createCacheController')->willReturn($controller);

        $container = new Container();
        $container->share(CacheControllerFactoryInterface::class, static fn (): Stub => $factory);

        $config = (new ReflectionClass(KunenaConfig::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty(KunenaConfig::class, 'config'))->setValue($config, ['linkPreviewBlock' => '']);

        $this->saved = [
            'container' => Factory::$container,
            'config'    => $this->replace(KunenaConfig::class, 'instance', $config),
            'root'      => $this->replace(Uri::class, 'root', ['prefix' => 'https://myforum.org', 'path' => '']),
            'fetches'   => $this->replace(KunenaLinkPreview::class, 'fetches', 0),
        ];
        Factory::$container = $container;
    }

    protected function tearDown(): void
    {
        if ($this->saved) {
            Factory::$container = $this->saved['container'];
            $this->replace(KunenaConfig::class, 'instance', $this->saved['config']);
            $this->replace(Uri::class, 'root', $this->saved['root']);
            $this->replace(KunenaLinkPreview::class, 'fetches', $this->saved['fetches']);
        }

        parent::tearDown();
    }

    private function replace(string $class, string $name, mixed $value): mixed
    {
        $property = new ReflectionProperty($class, $name);
        $old      = $property->getValue();
        $property->setValue(null, $value);

        return $old;
    }

    public function testThePageCountsAsFailedBeforeItIsRead(): void
    {
        // An address of the own network: fetchPage() refuses it at once, so the test does not wait for a site.
        $this->assertNull(KunenaLinkPreview::get('http://10.0.0.1/page.html'));

        $this->assertCount(2, $this->stored, 'Stored before the fetch and after it.');
        $this->assertNull($this->stored[0]['card'], 'Failed until it is read.');
    }
}
