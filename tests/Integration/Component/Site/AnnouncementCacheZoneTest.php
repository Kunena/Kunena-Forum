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

namespace Kunena\Tests\Integration\Component\Site;

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\User\User;
use Joomla\Input\Input;
use Kunena\Forum\Site\Controller\Widget\Announcement\WidgetAnnouncementDisplay;
use Kunena\Tests\Integration\LibraryTestCase;
use ReflectionClass;
use ReflectionProperty;

/**
 * The announcement at the top of the pages is kept in the cache with its date, which is in the time zone of the user who opened the
 * page first: a user of another time zone could read the date of the day before.
 */
final class AnnouncementCacheZoneTest extends LibraryTestCase
{
    public function testAUserOfAnotherTimeZoneHasACopyOfItsOwn(): void
    {
        $this->assertNotSame($this->context('Pacific/Auckland'), $this->context('America/New_York'));
        // Without a choice of his own: the time zone of the site.
        $this->assertSame($this->context('Europe/Paris'), $this->context(''));
    }

    private function context(string $zone): array
    {
        $user = $this->createStub(User::class);
        $user->method('getParam')->willReturn($zone);
        $app = $this->createStub(CMSApplication::class);
        $app->method('getIdentity')->willReturn($user);
        $app->method('get')->willReturn('Europe/Paris');

        $class   = new ReflectionClass(WidgetAnnouncementDisplay::class);
        $display = $class->newInstanceWithoutConstructor();

        foreach (['app' => $app, 'input' => new Input([])] as $name => $value) {
            (new ReflectionProperty(WidgetAnnouncementDisplay::class, $name))->setValue($display, $value);
        }

        return $class->getMethod('getCacheContext')->invoke($display);
    }
}
