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

namespace Kunena\Tests\Unit\Libraries\Kunena\User;

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Factory;
use Kunena\Forum\Libraries\Access\KunenaAccess;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\User\KunenaUser;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionProperty;

/**
 * The limits for new users (the captcha, no links and images) are not for the moderators ("Trusted users like moderators or
 * administrators are not affected"), also not for a moderator of one category with a few posts: he got the captcha, and his
 * posts lost their links.
 */
final class KunenaUserNewUserLimitsModeratorTest extends UnitTestCase
{
    private mixed $access = null;

    private mixed $application = null;

    protected function setUp(): void
    {
        $this->requireJoomla();
        $this->access      = (new ReflectionProperty(KunenaAccess::class, 'instance'))->getValue();
        $this->application = Factory::$application;

        $application = $this->createStub(CMSApplication::class);
        $application->method('isClient')->willReturn(false);
        Factory::$application = $application;
    }

    protected function tearDown(): void
    {
        (new ReflectionProperty(KunenaAccess::class, 'instance'))->setValue(null, $this->access);
        Factory::$application = $this->application;
    }

    public static function users(): array
    {
        return [
            'a moderator of one category'      => [[5 => [7 => 1]], [], false],
            'an administrator of one category' => [[], [5 => [7 => 1]], false],
            'a new member'                     => [[], [], true],
        ];
    }

    #[DataProvider('users')]
    public function testTheLimits(array $moderators, array $administrators, bool $limited): void
    {
        $access = self::bare(KunenaAccess::class, ['moderatorsByUserid' => $moderators, 'adminsByUserid' => $administrators]);
        (new ReflectionProperty(KunenaAccess::class, 'instance'))->setValue(null, $access);

        $user = self::bare(KunenaUser::class, [
            'userid'  => 5,
            'posts'   => 1,
            '_exists' => true,
            '_config' => self::bare(KunenaConfig::class, ['config' => [
                'captcha' => 1, 'captchaPostLimit' => 10, 'newUsersPreventPostUrlImages' => 1, 'minimalUserPostsAddUrlImage' => 10,
            ]]),
        ]);

        $this->assertSame($limited, $user->canDoCaptcha());
        $this->assertSame(!$limited, $user->checkUserAllowedLinksImages());
    }
}
