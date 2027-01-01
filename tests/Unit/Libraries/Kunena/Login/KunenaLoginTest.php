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

namespace Kunena\Tests\Unit\Libraries\Kunena\Login;

use Kunena\Forum\Libraries\Login\KunenaLogin;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The login of the forum goes to the first plugin which can do it (the one of Kunena, Community Builder, JomSocial...).
 */
final class KunenaLoginTest extends UnitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->requireJoomla();
    }

    private function login(object ...$plugins): KunenaLogin
    {
        return self::bare(KunenaLogin::class, ['instances' => $plugins]);
    }

    public function testTheFirstPluginWhichKnowsItAnswers(): void
    {
        $links = new class () {
            public function getRegistrationURL(): string
            {
                return '/register';
            }
        };
        $login = new class () {
            public array $seen = [];

            public function getRegistrationURL(): string
            {
                return '/other';
            }

            public function getRememberMe(): bool
            {
                return true;
            }

            public function loginUser(...$arguments): string
            {
                $this->seen = $arguments;

                return '';
            }

            public function logoutUser($return = null): string
            {
                return 'out:' . $return;
            }
        };
        $both = $this->login($links, $login);

        $this->assertTrue($both->enabled());
        $this->assertSame('/register', $both->getRegistrationURL());
        $this->assertTrue($both->getRememberMe());
        $this->assertSame('', $both->loginUser('anna', 'secret', true, '123456'));
        $this->assertSame(['anna', 'secret', true, '123456'], $login->seen);
        $this->assertSame('out:/forum', $both->logoutUser('/forum'));
    }

    public function testWithoutAPluginThereIsNoLogin(): void
    {
        $login = $this->login();

        $this->assertFalse($login->enabled());

        foreach (['getLoginURL', 'getLogoutURL', 'getParams', 'getRegistrationURL', 'getRememberMe', 'getRemindURL', 'getResetURL', 'logoutUser'] as $method) {
            $this->assertFalse($login->{$method}(), $method);
        }

        $this->assertFalse($login->loginUser('anna', 'secret'));
    }
}
