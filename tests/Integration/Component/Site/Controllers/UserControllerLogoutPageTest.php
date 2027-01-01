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

namespace Kunena\Tests\Integration\Component\Site\Controllers;

use Kunena\Forum\Libraries\Login\KunenaLogin;
use Kunena\Forum\Site\Controllers\UserController;
use Kunena\Tests\Integration\Component\ControllerTestCase;
use ReflectionClass;
use ReflectionProperty;

/**
 * The page after a logout in the forum: the one of the request (the login module), else the one of the option of the login plugin, else
 * the page where the user was. In a forum for members only that last one is a page which he may no longer see.
 */
final class UserControllerLogoutPageTest extends ControllerTestCase
{
    protected function controller(): string
    {
        return UserController::class;
    }

    private function logoutTo(string $option, array $request = [], string $token = 'post'): ?string
    {
        $login = self::bareLogin();
        (new ReflectionProperty(KunenaLogin::class, 'instances'))->setValue($login, [new readonly class ($option) {
            public function __construct(private string $page)
            {
            }

            public function logoutUser(): string
            {
                return '';
            }

            public function getLogoutReturnURL(): string
            {
                return $this->page;
            }
        }]);
        $this->replace(KunenaLogin::class, 'instance', $login);
        $this->runTask('logout', 10, $request, $token, 'site');

        return $this->redirect;
    }

    private static function bareLogin(): KunenaLogin
    {
        return (new ReflectionClass(KunenaLogin::class))->newInstanceWithoutConstructor();
    }

    public function testTheUserGoesToThePageOfTheOption(): void
    {
        $this->user(10);

        $this->assertSame('/welcome', $this->logoutTo('/welcome'));
    }

    public function testThePageOfTheRequestComesFirst(): void
    {
        $this->user(10);

        $this->assertSame('index.php?Itemid=5', $this->logoutTo('/welcome', ['return' => base64_encode('index.php?Itemid=5')]));
        // An address of another site is no page of the request.
        $this->assertSame('/welcome', $this->logoutTo('/welcome', ['return' => base64_encode('https://example.org/')]));
    }

    public function testWithoutTheOptionAndWithAWrongTokenTheUserGoesBack(): void
    {
        $this->user(10);

        $back = $this->logoutTo('');

        $this->assertNotSame('', (string) $back);
        $this->assertSame($back, $this->logoutTo('/welcome', [], 'wrong'));
    }
}
