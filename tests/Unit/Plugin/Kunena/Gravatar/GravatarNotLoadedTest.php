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

namespace Kunena\Tests\Unit\Plugin\Kunena\Gravatar;

use Kunena\Forum\Libraries\Event\KunenaGetAvatarEvent;
use Kunena\Forum\Plugin\Kunena\Gravatar\Extension\Gravatar;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use ReflectionClass;

/**
 * The plugin whose constructor returned before its parameters (the forum offline for the user, an old Kunena): it still gets the
 * event of the avatars, and every avatar (the users of the backend) gave "Call to a member function get() on null". It gives none.
 */
final class GravatarNotLoadedTest extends UnitTestCase
{
    public function testAPluginWithoutItsParametersGivesNoAvatar(): void
    {
        $this->requireJoomla();

        if (!class_exists(Gravatar::class)) {
            require_once Files::path('src/plugins/plg_kunena_gravatar/src/Extension/Gravatar.php');
        }

        // As the constructor leaves it when the forum is offline: no parent constructor, no parameters.
        $plugin = (new ReflectionClass(Gravatar::class))->newInstanceWithoutConstructor();
        $event  = (new ReflectionClass(KunenaGetAvatarEvent::class))->newInstanceWithoutConstructor();

        $plugin->onKunenaGetAvatar($event);

        $this->assertFalse($event->isStopped(), 'The event goes on to the other avatars.');
    }
}
