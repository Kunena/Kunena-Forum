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

namespace Kunena\Tests\Unit\Libraries\Kunena\Route;

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Multilanguage;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use ReflectionProperty;

/**
 * "Index ID", "Search ID"... of the configuration take one menu item: a visitor of another language was sent to a page which does not exist.
 */
final class KunenaRouteItemidOfSettingTest extends UnitTestCase
{
    private mixed $application = null;

    private mixed $enabled = null;

    protected function setUp(): void
    {
        parent::setUp();
        self::requireJoomla();
        $this->application = Factory::$application;
        $this->enabled     = Multilanguage::$enabled;

        // Loading the class reads the configuration, and stops at once in an application of the command line.
        if (!class_exists(KunenaRoute::class, false)) {
            $config = new ReflectionProperty(KunenaConfig::class, 'instance');
            $cli    = $this->createStub(CMSApplicationInterface::class);
            $cli->method('isClient')->willReturn(true);
            $config->setValue(null, $this->bare(KunenaConfig::class));
            Factory::$application = $cli;

            try {
                class_exists(KunenaRoute::class);
            } finally {
                $config->setValue(null, null);
                Factory::$application = $this->application;
            }
        }
    }

    protected function tearDown(): void
    {
        Factory::$application   = $this->application;
        Multilanguage::$enabled = $this->enabled;
        parent::tearDown();
    }

    private function itemid(mixed $setting, bool $multilingual): int
    {
        Multilanguage::$enabled = false;
        Factory::$application   = new readonly class ($multilingual) {
            public function __construct(private bool $multilingual)
            {
            }

            public function isClient(string $name): bool
            {
                return $name === 'site';
            }

            public function getLanguageFilter(): bool
            {
                return $this->multilingual;
            }

            public function getLanguage(): object
            {
                return new class () {
                    public function getTag(): string
                    {
                        return 'en-GB';
                    }
                };
            }

            public function getMenu(): object
            {
                return new class () {
                    public function getItem(int $id): ?object
                    {
                        $languages = [1 => '*', 2 => 'en-GB', 3 => 'nl-NL'];

                        return isset($languages[$id]) ? (object) ['id' => $id, 'language' => $languages[$id]] : null;
                    }
                };
            }
        };

        return KunenaRoute::getItemidOfSetting($setting);
    }

    public function testAnItemOfAnotherLanguageIsNotUsed(): void
    {
        $this->assertSame([1, 2, 0], [$this->itemid('1', true), $this->itemid('2', true), $this->itemid('3', true)]);
        // Without the language filter every item is for every page.
        $this->assertSame(3, $this->itemid('3', false));
    }

    public function testNoSettingAndADeletedItemGiveNone(): void
    {
        $this->assertSame([0, 0, 0], [$this->itemid('', true), $this->itemid(null, false), $this->itemid('99', false)]);
    }

    public function testThePagesReadTheSettingWithIt(): void
    {
        $pages = [
            'Application/Misc/Initial/MiscDisplay' => 'miscId', 'Category/Index/CategoryIndexDisplay' => 'indexId', 'Search/Form/SearchFormDisplay' => 'searchId',
            'Topic/Listing/Moderator/TopicListingModeratorDisplay' => 'moderatorsId', 'Topic/Listing/Recent/TopicListingRecentDisplay' => 'topicListId',
            'Topic/Listing/User/TopicListingUserDisplay' => 'profileId', 'User/Item/UserItemDisplay' => 'profileId',
        ];

        foreach ($pages as $page => $setting) {
            $code = Files::read('src/site/src/Controller/' . $page . '.php');
            $this->assertStringContainsString('KunenaRoute::getItemidOfSetting($this->config->' . $setting . ')', $code, $page);
            $this->assertStringNotContainsString('$itemid = $this->config->', $code, $page);
        }
    }
}
