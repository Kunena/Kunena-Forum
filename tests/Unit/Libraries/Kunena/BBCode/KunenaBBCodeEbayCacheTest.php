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

namespace Kunena\Tests\Unit\Libraries\Kunena\BBCode;

use Exception;
use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Cache\Controller\OutputController;
use Joomla\CMS\Factory;
use Joomla\DI\Container;
use Kunena\Forum\Libraries\BBCode\KunenaBBCodeLibrary;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\MockObject\Stub;
use stdClass;

/**
 * An item of eBay is asked once and then comes from the cache: the cache was made but never used, so each time a post with an item was
 * rendered, the page waited for two requests to eBay. The cache time of the forum (in seconds) was changed for the rest of the page.
 */
final class KunenaBBCodeEbayCacheTest extends UnitTestCase
{
    private ?Container $container = null;

    private bool $replaced = false;

    /** The options with which the cache was made. */
    private array $options = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->requireJoomla();

        // The parser is in the folder External of the library, and the library of the tags is in the file of KunenaBBCode.
        spl_autoload_register(static function ($class): void {
            if (str_starts_with($class, 'Nbbc\\')) {
                $file = Files::path('src/libraries/kunena/External/Nbbc/src/' . substr($class, 5) . '.php');

                if (is_file($file)) {
                    require_once $file;
                }
            }
        });

        if (!\defined('KPATH_FRAMEWORK')) {
            \define('KPATH_FRAMEWORK', Files::path('src/libraries/kunena'));
        }

        if (!class_exists(KunenaBBCodeLibrary::class, false)) {
            require_once Files::path('src/libraries/kunena/src/BBCode/KunenaBBCode.php');
        }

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

            public function setCaching($enabled): void
            {
            }

            public function setLifeTime($lt): void
            {
            }
        };

        $factory = $this->createStub(CacheControllerFactoryInterface::class);
        $factory->method('createCacheController')->willReturnCallback(function ($type, $options) use ($cache): object {
            $this->options = $options;

            return $cache;
        });

        $container = new Container();
        $container->share(CacheControllerFactoryInterface::class, static fn (): Stub => $factory);

        $this->container    = Factory::$container;
        $this->replaced     = true;
        Factory::$container = $container;
    }

    protected function tearDown(): void
    {
        if ($this->replaced) {
            Factory::$container = $this->container;
        }

        parent::tearDown();
    }

    /**
     * The library of the tags with an eBay which counts its requests, and which does not know the item 404.
     */
    private function library(): KunenaBBCodeLibrary
    {
        $library = new class () extends KunenaBBCodeLibrary {
            public static int $requests = 0;

            public function __construct()
            {
            }

            public static function getEbayItem(int $ItemID, KunenaConfig $config): stdClass
            {
                self::$requests++;

                if ($ItemID === 404) {
                    throw new Exception('Render ebay item: not found');
                }

                return (object) ['Title' => 'Item ' . $ItemID . ' of ' . $config->ebayAffiliateId, 'PictureURL' => ['https://i.ebayimg.com/1.jpg']];
            }
        };

        $library::$requests = 0;

        return $library;
    }

    private function config(array $values = []): KunenaConfig
    {
        return self::bare(KunenaConfig::class, ['config' => $values + [
            'ebayApiKey' => 'key', 'ebayCertId' => 'cert', 'ebayAffiliateId' => 'me', 'cacheTime' => '300',
        ]]);
    }

    public function testAnItemIsAskedOnce(): void
    {
        $library = $this->library();
        $first   = $library::getEbayItemFromCache(1, $this->config());

        $this->assertSame('Item 1 of me', $first->Title);
        $this->assertEquals($first, $library::getEbayItemFromCache(1, $this->config()));
        $this->assertSame(1, $library::$requests);

        $this->assertSame('Item 2 of me', $library::getEbayItemFromCache(2, $this->config())->Title);
        $this->assertSame(2, $library::$requests);
    }

    public function testAnItemWhichEbayDoesNotGiveIsAskedOnce(): void
    {
        $library = $this->library();

        for ($i = 0; $i < 2; $i++) {
            try {
                $library::getEbayItemFromCache(404, $this->config());
                $this->fail('No item: an exception, for which the post shows the link.');
            } catch (Exception $e) {
                $this->assertStringContainsString('ebay item', $e->getMessage());
            }
        }

        $this->assertSame(1, $library::$requests);
    }

    public function testOtherKeysAskAgain(): void
    {
        $library = $this->library();
        $library::getEbayItemFromCache(1, $this->config());

        $this->assertSame('Item 1 of you', $library::getEbayItemFromCache(1, $this->config(['ebayAffiliateId' => 'you']))->Title);

        $library::getEbayItemFromCache(1, $this->config(['ebayCertId' => 'corrected']));
        $this->assertSame(3, $library::$requests);
    }

    public function testTheCacheTimeOfTheForumIsInSecondsAndStaysAsItIs(): void
    {
        $library = $this->library();
        $library::getEbayItemFromCache(1, $this->config());

        $this->assertTrue($this->options['caching']);
        $this->assertSame(5, $this->options['lifetime'], 'The cache of Joomla counts in minutes.');

        $config = $this->config(['cacheTime' => '0']);
        $library::getEbayItemFromCache(2, $config);

        $this->assertSame(1, $this->options['lifetime']);
        $this->assertSame('0', $config->cacheTime);
    }
}
