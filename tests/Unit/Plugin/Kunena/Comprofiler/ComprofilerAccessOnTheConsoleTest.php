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

namespace Kunena\Tests\Unit\Plugin\Kunena\Comprofiler;

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Factory;
use Kunena\Forum\Plugin\Kunena\Comprofiler\Extension\Comprofiler;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The mail queue is sent by the website or by the console (a cron job). The plugin gave the rights of the categories of Community
 * Builder only on the website: on the console a user who left the group since the message was posted still got its e-mail.
 */
class ComprofilerAccessOnTheConsoleTest extends UnitTestCase
{
    private mixed $application = null;

    protected function setUp(): void
    {
        $this->requireJoomla();

        $this->application = Factory::$application;

        // Not through the autoloader: that may give the plugin of the site of KUNENA_TEST_JOOMLA.
        if (!class_exists(Comprofiler::class, false)) {
            require_once \dirname(__DIR__, 5) . '/src/plugins/plg_kunena_comprofiler/src/Extension/Comprofiler.php';
        }
    }

    protected function tearDown(): void
    {
        if (\defined('JVERSION')) {
            Factory::$application = $this->application;
        }
    }

    public static function clients(): array
    {
        return ['site' => ['site', true], 'administrator' => ['administrator', true], 'console' => ['cli', false]];
    }

    #[DataProvider('clients')]
    public function testTheRightsAreGivenInEveryApplication(string $client, bool $pages): void
    {
        $application = $this->createStub(CMSApplication::class);
        $application->method('isClient')->willReturnCallback(static fn ($name) => $name === $client);
        Factory::$application = $application;

        $events = Comprofiler::getSubscribedEvents();

        $this->assertSame('onKunenaGetAccessControl', $events['onKunenaGetAccessControl'] ?? null);
        // The avatars, the profiles and the menus belong to a page.
        $this->assertSame($pages, isset($events['onKunenaGetProfile'], $events['onKunenaDisplay']));
    }
}
