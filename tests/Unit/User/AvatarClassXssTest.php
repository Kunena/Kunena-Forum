<?php

/**
 * Kunena Component
 *
 * Regression test: the shape of the avatars (a setting of the template) went into class="" of every avatar as it was stored. Who could
 * save the settings of a template put a script into all pages with it.
 *
 * @package         Kunena.Tests
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 **/

namespace Kunena\Tests\Unit\User;

use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Integration\KunenaAvatar;
use Kunena\Forum\Libraries\User\KunenaUser;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class AvatarClassXssTest extends TestCase
{
    private function link(string $class, string $icons): string
    {
        \defined('_JEXEC') || \define('_JEXEC', 1);

        require_once __DIR__ . '/fixtures/avatar_stubs.php';
        require_once __DIR__ . '/../../../src/libraries/kunena/src/Integration/KunenaAvatar.php';

        KunenaFactory::$icons = $icons;

        $avatar = new class () extends KunenaAvatar {
            public function __construct()
            {
            }

            public function getURL(KunenaUser $user, $sizex = 90, int $sizey = 90): string
            {
                return 'https://example.org/avatar.png';
            }
        };

        return $avatar->getLink(new KunenaUser(), $class, 90, 90);
    }

    public function testTheClassBringsNoHtml(): void
    {
        foreach (['fa', 'svg'] as $icons) {
            $this->assertStringNotContainsString('<script', $this->link('x"><script>alert(1)</script>', $icons), $icons);
        }
    }

    public function testTheClassesOfTheTemplateStay(): void
    {
        $this->assertStringContainsString('class="rounded-circle green"', $this->link('rounded-circle green', 'fa'));
        $this->assertStringContainsString('class="kavatar"', $this->link('none', 'svg'));
    }
}
