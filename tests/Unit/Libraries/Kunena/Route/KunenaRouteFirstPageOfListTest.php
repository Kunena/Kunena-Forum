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
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionProperty;

/**
 * The form of the period of a list goes to the address of its first page without a period: a list opened by a link with one (sel=24, in
 * the path with Kunena's own addresses) had that period again on its second page and after each refresh.
 */
final class KunenaRouteFirstPageOfListTest extends UnitTestCase
{
    protected function setUp(): void
    {
        $this->requireJoomla();
        $this->loadRoute();
    }

    /**
     * Loading KunenaRoute runs KunenaRoute::initialize(), which needs the configuration and an application: an empty configuration
     * and an application of the command line, for which it stops at once, both taken back afterwards.
     */
    private function loadRoute(): void
    {
        if (class_exists(KunenaRoute::class, false)) {
            return;
        }

        $config      = new ReflectionProperty(KunenaConfig::class, 'instance');
        $application = Factory::$application;
        $cli         = $this->createStub(CMSApplicationInterface::class);
        $cli->method('isClient')->willReturn(true);

        $config->setValue(null, $this->bare(KunenaConfig::class));
        Factory::$application = $cli;

        try {
            class_exists(KunenaRoute::class);
        } finally {
            $config->setValue(null, null);
            Factory::$application = $application;
        }
    }

    public static function addresses(): array
    {
        return [
            'in the path'            => ['https://example.org/forum/recent/sel-24?start=20', 'https://example.org/forum/recent'],
            'all the time'           => ['https://example.org/forum/recent/mode-topics/sel--1?tag=php', 'https://example.org/forum/recent/mode-topics?tag=php'],
            'with a suffix'          => ['https://example.org/forum/recent/sel-24.html', 'https://example.org/forum/recent.html'],
            'in the query'           => ['https://example.org/index.php?option=com_kunena&sel=24&limitstart=20', 'https://example.org/index.php?option=com_kunena'],
            'a category named alike' => ['https://example.org/forum/sel-24-hours/fauthor?fq=sel', 'https://example.org/forum/sel-24-hours/fauthor?fq=sel'],
        ];
    }

    #[DataProvider('addresses')]
    public function testTheAddressHasNoPeriodAndNoPage(string $address, string $expected): void
    {
        $this->assertSame($expected, KunenaRoute::firstPageOfList($address));
    }

    public function testTheFormsOfThePeriodUseIt(): void
    {
        foreach (['aurelia/layouts/topic/list', 'aurelia/layouts/message/list', 'agora/layouts/topic/list'] as $layout) {
            $code = Files::read("src/site/template/$layout/default.php");

            $this->assertStringContainsString('$firstPage = KunenaRoute::firstPageOfList(', $code, $layout);
            $this->assertMatchesRegularExpression('/action="<\?php echo \$this->escape\(\$firstPage\); \?>"\s+id="[^"]+" name="timeselect"/', $code, $layout);
        }
    }
}
